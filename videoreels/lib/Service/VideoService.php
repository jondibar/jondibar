<?php

declare(strict_types=1);

namespace OCA\VideoReels\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use Psr\Log\LoggerInterface;

class VideoService {
	/** Image types an Apple Live Photo can be paired with */
	private const LIVE_PHOTO_IMAGE_EXTENSIONS = ['heic', 'heif', 'jpg', 'jpeg'];

	public function __construct(
		private IRootFolder $rootFolder,
		private IFilesMetadataManager $metadataManager,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Resolve a folder inside the user's home.
	 *
	 * @throws NotFoundException if it does not exist or is not a folder
	 */
	public function getFolder(string $userId, string $path): Folder {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$node = $path === '/' ? $userFolder : $userFolder->get($path);
		if (!$node instanceof Folder) {
			throw new NotFoundException('Not a folder: ' . $path);
		}
		return $node;
	}

	/**
	 * All videos inside the folder, recursively, newest first.
	 * Uses the file cache (searchByMime), so no filesystem scan is needed.
	 * The video part of Apple Live Photos is left out.
	 *
	 * @return list<array{id:int,name:string,path:string,mime:string,size:int|float,mtime:int,etag:string}>
	 */
	public function listVideos(string $userId, string $path): array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$folder = $this->getFolder($userId, $path);

		$videos = [];
		foreach ($folder->searchByMime('video') as $node) {
			if (!$node instanceof File || !$node->isReadable()) {
				continue;
			}
			$relative = $userFolder->getRelativePath($node->getPath());
			if ($relative === null) {
				continue;
			}
			$videos[] = [
				'id' => (int)$node->getId(),
				'name' => $node->getName(),
				'path' => $relative,
				'mime' => $node->getMimetype(),
				'size' => $node->getSize(),
				'mtime' => $node->getMTime(),
				'etag' => $node->getEtag(),
			];
		}

		$videos = $this->removeLivePhotos($folder, $userFolder, $videos);

		usort($videos, static fn (array $a, array $b): int => [$b['mtime'], $a['path']] <=> [$a['mtime'], $b['path']]);
		return $videos;
	}

	/**
	 * An Apple Live Photo is an image (IMG_1234.HEIC/.JPG) plus a short video
	 * (IMG_1234.MOV). Detected in two ways:
	 *  1. Nextcloud links both files itself (metadata "files-live-photo")
	 *  2. fallback for files not yet processed: a .mov next to an image with the same name
	 *
	 * @param list<array<string,mixed>> $videos
	 * @return list<array<string,mixed>>
	 */
	private function removeLivePhotos(Folder $folder, Folder $userFolder, array $videos): array {
		if ($videos === []) {
			return $videos;
		}

		// 1) Nextcloud's own Live Photo pairing
		$linked = [];
		try {
			$ids = array_map(static fn (array $v): int => $v['id'], $videos);
			foreach (array_chunk($ids, 500) as $chunk) {
				foreach ($this->metadataManager->getMetadataForFiles($chunk) as $fileId => $metadata) {
					if ($metadata->hasKey('files-live-photo')) {
						$linked[(int)$fileId] = true;
					}
				}
			}
		} catch (\Throwable $e) {
			$this->logger->debug('Video Reels: could not read live photo metadata', ['exception' => $e]);
		}

		// 2) .mov with an image of the same name in the same folder
		$movCandidates = array_filter($videos, static fn (array $v): bool => self::isMov($v['name']));
		$images = [];
		if ($movCandidates !== []) {
			foreach ($folder->searchByMime('image') as $image) {
				$ext = strtolower(pathinfo($image->getName(), PATHINFO_EXTENSION));
				if (!in_array($ext, self::LIVE_PHOTO_IMAGE_EXTENSIONS, true)) {
					continue;
				}
				$relative = $userFolder->getRelativePath($image->getPath());
				if ($relative !== null) {
					$images[self::stemKey($relative)] = true;
				}
			}
		}

		return array_values(array_filter($videos, static function (array $v) use ($linked, $images): bool {
			if (isset($linked[$v['id']])) {
				return false;
			}
			return !(self::isMov($v['name']) && isset($images[self::stemKey($v['path'])]));
		}));
	}

	private static function isMov(string $name): bool {
		return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'mov';
	}

	/** "/Photos/IMG_1234.HEIC" -> "/photos/img_1234" */
	private static function stemKey(string $path): string {
		$dot = strrpos($path, '.');
		$slash = strrpos($path, '/');
		if ($dot !== false && ($slash === false || $dot > $slash)) {
			$path = substr($path, 0, $dot);
		}
		return mb_strtolower($path);
	}
}
