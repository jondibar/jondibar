<?php

declare(strict_types=1);

namespace OCA\VideoReels\Service;

use OCA\VideoReels\AppInfo\Application;
use OCP\Files\File;
use OCP\Files\IAppData;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IAppConfig;
use OCP\IBinaryFinder;
use OCP\IConfig;
use OCP\ITempManager;
use OCP\Files\AppData\IAppDataFactory;
use Psr\Log\LoggerInterface;

/**
 * Creates small "mobile" (SD) versions of videos with ffmpeg and stores them in
 * the app data folder (not visible in the user's files).
 *
 * File names: "<fileId>-<etag>.mp4"  transcoded version
 *             "<fileId>-<etag>.orig" marker: original is already small enough
 *             "<fileId>-<etag>.fail" marker: ffmpeg failed (retried when the file changes)
 */
class TranscodeService {
	public const STATUS_READY = 'ready';
	public const STATUS_ORIGINAL = 'original';
	public const STATUS_FAILED = 'failed';

	/** Short side of the mobile version in pixels */
	private const TARGET_SHORT_SIDE = 720;
	/** Originals up to this bitrate (bit/s) and size are used as they are */
	private const ORIGINAL_MAX_BITRATE = 2_500_000;

	private IAppData $appData;
	private ?ISimpleFolder $folder = null;

	public function __construct(
		IAppDataFactory $appDataFactory,
		private IRootFolder $rootFolder,
		private IConfig $config,
		private IAppConfig $appConfig,
		private IBinaryFinder $binaryFinder,
		private ITempManager $tempManager,
		private SettingsService $settings,
		private VideoService $videos,
		private LoggerInterface $logger,
	) {
		$this->appData = $appDataFactory->get(Application::APP_ID);
	}

	// ------------------------------------------------------------- binaries

	public function getFfmpegPath(): ?string {
		$configured = $this->appConfig->getValueString(Application::APP_ID, 'ffmpeg_path', '');
		if ($configured === '') {
			$configured = (string)$this->config->getSystemValue('preview_ffmpeg_path', '');
		}
		if ($configured !== '' && is_executable($configured)) {
			return $configured;
		}
		$found = $this->binaryFinder->findBinaryPath('ffmpeg');
		return $found !== false ? $found : null;
	}

	public function getFfprobePath(): ?string {
		$ffmpeg = $this->getFfmpegPath();
		if ($ffmpeg !== null) {
			$candidate = dirname($ffmpeg) . '/ffprobe';
			if (is_executable($candidate)) {
				return $candidate;
			}
		}
		$found = $this->binaryFinder->findBinaryPath('ffprobe');
		return $found !== false ? $found : null;
	}

	public function isAvailable(): bool {
		return $this->getFfmpegPath() !== null;
	}

	// --------------------------------------------------------------- storage

	private function getFolder(): ISimpleFolder {
		if ($this->folder === null) {
			try {
				$this->folder = $this->appData->getFolder('mobile');
			} catch (NotFoundException) {
				$this->folder = $this->appData->newFolder('mobile');
			}
		}
		return $this->folder;
	}

	public static function key(int $fileId, string $etag): string {
		return $fileId . '-' . preg_replace('/[^A-Za-z0-9]/', '', $etag);
	}

	/**
	 * Map of all stored names for a quick status lookup.
	 *
	 * @return array<string, true>
	 */
	public function getStoredNames(): array {
		$names = [];
		try {
			foreach ($this->getFolder()->getDirectoryListing() as $file) {
				$names[$file->getName()] = true;
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Could not list transcoded videos', ['exception' => $e]);
		}
		return $names;
	}

	/**
	 * @param array<string, true> $stored
	 */
	public static function statusFor(int $fileId, string $etag, array $stored): ?string {
		$key = self::key($fileId, $etag);
		return match (true) {
			isset($stored[$key . '.mp4']) => self::STATUS_READY,
			isset($stored[$key . '.orig']) => self::STATUS_ORIGINAL,
			isset($stored[$key . '.fail']) => self::STATUS_FAILED,
			default => null,
		};
	}

	public function getMobileFile(File $file): ?ISimpleFile {
		try {
			return $this->getFolder()->getFile(self::key((int)$file->getId(), $file->getEtag()) . '.mp4');
		} catch (NotFoundException) {
			return null;
		}
	}

	// ------------------------------------------------------------ processing

	/**
	 * Transcode everything that is missing for all users that use the app.
	 *
	 * @param callable(string):void|null $log
	 * @return bool true if all videos were handled (no time limit hit)
	 */
	public function processAll(?int $deadline = null, ?string $onlyUser = null, ?callable $log = null): bool {
		$lock = $this->acquireLock();
		if ($lock === null) {
			$log && $log('Another transcoding run is already active.');
			return false;
		}

		try {
			$stored = $this->getStoredNames();
			$validKeys = [];
			$complete = true;

			$users = $onlyUser !== null ? [$onlyUser] : $this->settings->getUsers();
			foreach ($users as $userId) {
				$folderPath = $this->settings->getFolder($userId);
				if ($folderPath === '') {
					continue;
				}
				try {
					$list = $this->videos->listVideos($userId, $folderPath);
				} catch (\Throwable $e) {
					$log && $log("Skipping $userId: folder $folderPath not readable");
					continue;
				}
				$userFolder = $this->rootFolder->getUserFolder($userId);

				$todo = [];
				foreach ($list as $video) {
					$key = self::key($video['id'], $video['etag']);
					$validKeys[$key] = true;
					if (self::statusFor($video['id'], $video['etag'], $stored) === null) {
						$todo[] = $video;
					}
				}
				$log && $log(sprintf('%s: %d videos, %d to transcode', $userId, count($list), count($todo)));

				foreach ($todo as $i => $video) {
					if ($deadline !== null && time() >= $deadline) {
						$complete = false;
						break 2;
					}
					$file = $userFolder->getFirstNodeById($video['id']);
					if (!$file instanceof File) {
						continue;
					}
					$log && $log(sprintf('  [%d/%d] %s', $i + 1, count($todo), $video['path']));
					$result = $this->transcode($file);
					$stored[self::key($video['id'], $video['etag']) . '.' . $result] = true;
					$log && $log('        -> ' . $result);
				}
			}

			if ($complete && $onlyUser === null) {
				$this->cleanup($validKeys);
			}
			return $complete;
		} finally {
			flock($lock, LOCK_UN);
			fclose($lock);
		}
	}

	/**
	 * @return 'mp4'|'orig'|'fail' the suffix that was stored
	 */
	public function transcode(File $file): string {
		$ffmpeg = $this->getFfmpegPath();
		if ($ffmpeg === null) {
			throw new \RuntimeException('ffmpeg not found');
		}
		$key = self::key((int)$file->getId(), $file->getEtag());
		$folder = $this->getFolder();

		$input = $file->getStorage()->getLocalFile($file->getInternalPath());
		if ($input === false || !is_readable($input)) {
			$folder->newFile($key . '.fail', 'no local file');
			return 'fail';
		}

		if ($this->originalIsSmall($input)) {
			$folder->newFile($key . '.orig', '');
			return 'orig';
		}

		$output = $this->tempManager->getTemporaryFile('.mp4');
		if ($output === false) {
			throw new \RuntimeException('Could not create temporary file');
		}

		$s = self::TARGET_SHORT_SIDE;
		// limit the short side to 720px, keep aspect ratio and even dimensions
		$scale = "scale=w='if(gte(iw,ih),-2,trunc(min($s,iw)/2)*2)':h='if(gte(iw,ih),trunc(min($s,ih)/2)*2,-2)'";
		$cmd = [
			$ffmpeg, '-nostdin', '-y', '-hide_banner', '-loglevel', 'error',
			'-i', $input,
			'-map', '0:v:0', '-map', '0:a:0?',
			'-vf', $scale,
			'-c:v', 'libx264', '-preset', 'veryfast', '-profile:v', 'high', '-pix_fmt', 'yuv420p',
			'-crf', '26', '-maxrate', '2000k', '-bufsize', '4000k',
			'-g', '60',
			'-c:a', 'aac', '-b:a', '96k', '-ac', '2',
			// moov atom at the start: playback can begin after the first bytes
			'-movflags', '+faststart',
			$output,
		];

		[$exitCode, $stderr] = $this->run($cmd);
		try {
			if ($exitCode !== 0 || !is_file($output) || filesize($output) === 0) {
				$this->logger->warning('Video Reels: transcoding failed for ' . $file->getPath() . ': ' . substr($stderr, 0, 1000));
				$folder->newFile($key . '.fail', substr($stderr, 0, 4000));
				return 'fail';
			}
			$handle = fopen($output, 'rb');
			$folder->newFile($key . '.mp4', $handle);
			if (is_resource($handle)) {
				fclose($handle);
			}
			return 'mp4';
		} finally {
			@unlink($output);
		}
	}

	/**
	 * H.264 videos that are already <= 720p and low bitrate do not need a copy.
	 */
	private function originalIsSmall(string $input): bool {
		$ffprobe = $this->getFfprobePath();
		if ($ffprobe === null) {
			return false;
		}
		[$exitCode, , $stdout] = $this->run([
			$ffprobe, '-v', 'error', '-select_streams', 'v:0',
			'-show_entries', 'stream=codec_name,width,height:format=bit_rate,format_name',
			'-of', 'json', $input,
		]);
		if ($exitCode !== 0) {
			return false;
		}
		$info = json_decode($stdout, true);
		$stream = $info['streams'][0] ?? null;
		if (!is_array($stream)) {
			return false;
		}
		$shortSide = min((int)($stream['width'] ?? 0), (int)($stream['height'] ?? 0));
		$bitrate = (int)($info['format']['bit_rate'] ?? PHP_INT_MAX);
		$isMp4 = str_contains((string)($info['format']['format_name'] ?? ''), 'mp4');
		return ($stream['codec_name'] ?? '') === 'h264'
			&& $isMp4
			&& $shortSide > 0 && $shortSide <= self::TARGET_SHORT_SIDE
			&& $bitrate <= self::ORIGINAL_MAX_BITRATE;
	}

	/**
	 * @param list<string> $cmd
	 * @return array{0:int,1:string,2:string} exit code, stderr, stdout
	 */
	private function run(array $cmd): array {
		// lower priority so the web server stays responsive
		$nice = $this->binaryFinder->findBinaryPath('nice');
		if ($nice !== false) {
			array_unshift($cmd, $nice, '-n', '15');
		}
		$proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		if (!is_resource($proc)) {
			return [-1, 'proc_open failed', ''];
		}
		$stdout = stream_get_contents($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		return [proc_close($proc), (string)$stderr, (string)$stdout];
	}

	/**
	 * Remove versions of files that were deleted, changed or moved out of the folder.
	 *
	 * @param array<string, true> $validKeys
	 */
	private function cleanup(array $validKeys): void {
		try {
			foreach ($this->getFolder()->getDirectoryListing() as $file) {
				$key = preg_replace('/\.(mp4|orig|fail)$/', '', $file->getName());
				if (!isset($validKeys[$key])) {
					$file->delete();
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Video Reels: cleanup failed', ['exception' => $e]);
		}
	}

	/**
	 * @return resource|null
	 */
	private function acquireLock() {
		$path = rtrim($this->tempManager->getTempBaseDir(), '/') . '/videoreels-transcode.lock';
		$handle = @fopen($path, 'c');
		if ($handle === false) {
			return null;
		}
		if (!flock($handle, LOCK_EX | LOCK_NB)) {
			fclose($handle);
			return null;
		}
		return $handle;
	}
}
