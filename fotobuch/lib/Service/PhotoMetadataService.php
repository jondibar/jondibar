<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCP\Files\File;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use OCP\IDateTimeZone;
use Psr\Log\LoggerInterface;

/**
 * Capture time, size and position of photos.
 *
 * Normally the app "Photos" has stored both. It has not for files that were never indexed,
 * and for HEIC it stores the file date and ignores rotation. In these cases the header of the
 * file is read once, and the result is stored next to the other metadata in the database.
 */
class PhotoMetadataService {
	private const PHOTOS_EXIF = 'photos-exif';
	private const PHOTOS_DATE = 'photos-original_date_time';
	private const PHOTOS_SIZE = 'photos-size';
	private const PHOTOS_GPS = 'photos-gps';
	private const OWN = 'fotobuch-image';
	/** Count up when more is read from the files, then all are read again once */
	private const OWN_VERSION = 2;
	/** Naming the format keeps ImageMagick from guessing it, disguised files could reach unsafe decoders */
	private const DECODERS = [
		'image/avif' => 'AVIF',
		'image/bmp' => 'BMP',
		'image/gif' => 'GIF',
		'image/heic' => 'HEIC',
		'image/heif' => 'HEIC',
		'image/jpeg' => 'JPEG',
		'image/png' => 'PNG',
		'image/tiff' => 'TIFF',
		'image/webp' => 'WEBP',
	];
	private const FORMAT = 'Y-m-d\TH:i:s';

	public function __construct(
		private IFilesMetadataManager $manager,
		private IDateTimeZone $timeZone,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @param list<File> $files
	 * @return list<Photo> in the same order
	 */
	public function describe(array $files, string $userId): array {
		$known = [];
		foreach (array_chunk($files, 1000) as $chunk) {
			$known += $this->manager->getMetadataForFiles(array_map(static fn (File $file): int => $file->getId(), $chunk));
		}
		$zone = $this->timeZone->getTimeZone(userId: $userId);

		return array_map(function (File $file) use ($known, $zone): Photo {
			$metadata = $known[$file->getId()] ?? null;
			$own = $this->needsOwnReading($file, $metadata) ? $this->ownReading($file, $metadata) : null;
			$size = $own ?? ($metadata?->hasKey(self::PHOTOS_SIZE) ? $metadata->getArray(self::PHOTOS_SIZE) : []);
			$gps = isset($own['latitude']) || !$metadata?->hasKey(self::PHOTOS_GPS) ? $own : $metadata->getArray(self::PHOTOS_GPS);
			[$latitude, $longitude] = self::position($gps['latitude'] ?? null, $gps['longitude'] ?? null);
			$captured = $own['takenAt'] ?? $this->fromExif($metadata);

			return new Photo(
				$file->getId(),
				$file->getName(),
				$captured ?? $this->fromTimestamp($file, $metadata, $zone),
				self::positive($size['width'] ?? null),
				self::positive($size['height'] ?? null),
				$file->getMTime(),
				(int)$file->getSize(),
				$captured !== null,
				$latitude,
				$longitude,
			);
		}, $files);
	}

	private function needsOwnReading(File $file, ?IFilesMetadata $metadata): bool {
		return in_array($file->getMimeType(), ['image/heic', 'image/heif'], true)
			|| $metadata === null
			|| !$metadata->hasKey(self::PHOTOS_DATE)
			|| !$metadata->hasKey(self::PHOTOS_SIZE);
	}

	/**
	 * @return array{takenAt: ?string, width: ?int, height: ?int, latitude: ?float, longitude: ?float}
	 */
	private function ownReading(File $file, ?IFilesMetadata $metadata): array {
		// The ETag alone stays the same when a file changes twice within a second
		$version = implode('-', [self::OWN_VERSION, $file->getEtag(), $file->getMTime(), $file->getSize()]);
		$stored = $metadata?->hasKey(self::OWN) ? $metadata->getArray(self::OWN) : [];
		if (($stored['version'] ?? null) === $version) {
			return $stored;
		}

		$result = $this->readHeader($file);
		try {
			$metadata ??= $this->manager->getMetadata($file->getId(), true);
			$metadata->setArray(self::OWN, [...$result, 'version' => $version]);
			$this->manager->saveMetadata($metadata);
		} catch (\Exception $e) {
			// Only costs time: the file is read again next time
			$this->logger->warning('Could not store the metadata of file ' . $file->getId(), ['exception' => $e]);
		}
		return $result;
	}

	/**
	 * @return array{takenAt: ?string, width: ?int, height: ?int, latitude: ?float, longitude: ?float}
	 */
	private function readHeader(File $file): array {
		$nothing = ['takenAt' => null, 'width' => null, 'height' => null, 'latitude' => null, 'longitude' => null];
		$decoder = self::DECODERS[$file->getMimeType()] ?? null;
		if ($decoder === null || !extension_loaded('imagick')) {
			return $nothing;
		}
		try {
			// For search results, $file->getInternalPath() is relative to the searched folder, so ask the mount
			$mount = $file->getMountPoint();
			$path = $mount->getStorage()?->getLocalFile($mount->getInternalPath($file->getPath()));
			if (!is_string($path)) {
				return $nothing;
			}
			$image = new \Imagick();
			$image->pingImage("$decoder:$path");
			$width = $image->getImageWidth();
			$height = $image->getImageHeight();
			// HEIC arrives already turned and reports an orientation of 1
			if ($image->getImageOrientation() >= \Imagick::ORIENTATION_LEFTTOP) {
				[$width, $height] = [$height, $width];
			}
			$exif = $image->getImageProperties('exif:*');
			$image->clear();
			return [
				'takenAt' => self::parseExifDate($exif['exif:DateTimeOriginal'] ?? null),
				'width' => $width,
				'height' => $height,
				'latitude' => self::parseDegrees($exif['exif:GPSLatitude'] ?? null, $exif['exif:GPSLatitudeRef'] ?? null),
				'longitude' => self::parseDegrees($exif['exif:GPSLongitude'] ?? null, $exif['exif:GPSLongitudeRef'] ?? null),
			];
		} catch (\Exception $e) {
			$this->logger->debug('No image header in file ' . $file->getId(), ['exception' => $e]);
			return $nothing;
		}
	}

	private function fromExif(?IFilesMetadata $metadata): ?string {
		return $metadata?->hasKey(self::PHOTOS_EXIF)
			? self::parseExifDate($metadata->getArray(self::PHOTOS_EXIF)['DateTimeOriginal'] ?? null)
			: null;
	}

	/**
	 * Without EXIF, Photos stores a date from the file name or else one of the file dates.
	 */
	private function fromTimestamp(File $file, ?IFilesMetadata $metadata, \DateTimeZone $zone): string {
		$timestamp = $metadata?->hasKey(self::PHOTOS_DATE) ? $metadata->getInt(self::PHOTOS_DATE) : $file->getMTime();
		if ($timestamp !== $file->getMTime() && $timestamp !== $file->getUploadTime()) {
			// From the file name. It was read in the time zone of PHP, so undo exactly that.
			$zone = new \DateTimeZone(date_default_timezone_get());
		}
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($zone)->format(self::FORMAT);
	}

	/** EXIF dates are local time already */
	private static function parseExifDate(mixed $value): ?string {
		if (!is_string($value) || !preg_match('/^(\d{4}):(\d\d):(\d\d) (\d\d):(\d\d):(\d\d)/', $value, $p)) {
			return null;
		}
		if ((int)$p[1] === 0 || !checkdate((int)$p[2], (int)$p[3], (int)$p[1]) || $p[4] > '23' || $p[5] > '59' || $p[6] > '59') {
			return null;
		}
		return "$p[1]-$p[2]-$p[3]T$p[4]:$p[5]:$p[6]";
	}

	/**
	 * @param mixed $value Degrees, minutes and seconds as fractions: "46/1, 57/1, 1234/100"
	 * @param mixed $direction N, S, E or W
	 */
	private static function parseDegrees(mixed $value, mixed $direction): ?float {
		if (!is_string($value) || !is_string($direction) || !preg_match('/^[NSEW]/', $direction)) {
			return null;
		}
		$degrees = 0.0;
		foreach (explode(',', $value) as $i => $part) {
			$fraction = array_map(floatval(...), explode('/', $part));
			$divisor = $fraction[1] ?? 1.0;
			if ($divisor === 0.0 || $i > 2) {
				return null;
			}
			$degrees += $fraction[0] / $divisor / 60 ** $i;
		}
		return in_array($direction[0], ['S', 'W'], true) ? -$degrees : $degrees;
	}

	/**
	 * @return array{?float, ?float}
	 */
	private static function position(mixed $latitude, mixed $longitude): array {
		$valid = is_numeric($latitude) && is_numeric($longitude)
			&& abs($latitude) <= 90 && abs($longitude) <= 180
			// Written by cameras that have not found their position yet
			&& ((float)$latitude !== 0.0 || (float)$longitude !== 0.0);
		return $valid ? [(float)$latitude, (float)$longitude] : [null, null];
	}

	private static function positive(mixed $value): ?int {
		return is_numeric($value) && $value > 0 ? (int)$value : null;
	}
}
