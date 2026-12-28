<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;

/**
 * Finds photos. Strictly read-only, and always through the folder of the given user.
 */
class PhotoService {
	private const KEY_DATE = 'photos-original_date_time';
	private const KEY_SIZE = 'photos-size';

	public function __construct(
		private IRootFolder $rootFolder,
		private IFilesMetadataManager $metadata,
	) {
	}

	/**
	 * All images of a folder including subfolders, oldest first.
	 *
	 * @return list<array{fileId: int, name: string, takenAt: int, width: ?int, height: ?int}>
	 * @throws NotFoundException if the folder is missing, unreadable or not a folder
	 */
	public function listFolder(string $userId, string $path): array {
		$folder = $this->rootFolder->getUserFolder($userId)->get($path);
		if (!$folder instanceof Folder || !$folder->isReadable()) {
			throw new NotFoundException();
		}

		$files = array_values(array_filter(
			$folder->searchByMime('image'),
			static fn ($node): bool => $node instanceof File && $node->isReadable(),
		));
		$metadata = $this->metadata->getMetadataForFiles(
			array_map(static fn (File $file): int => $file->getId(), $files),
		);

		$photos = array_map(
			fn (File $file): array => $this->describe($file, $metadata[$file->getId()] ?? null),
			$files,
		);
		usort($photos, static fn (array $a, array $b): int => $a['takenAt'] <=> $b['takenAt']
			?: strnatcasecmp($a['name'], $b['name'])
			?: $a['fileId'] <=> $b['fileId']);
		return $photos;
	}

	/**
	 * @return array{fileId: int, name: string, takenAt: int, width: ?int, height: ?int}
	 */
	private function describe(File $file, ?IFilesMetadata $metadata): array {
		// Files that were never indexed have no metadata; they are shown all the same
		$takenAt = $metadata?->hasKey(self::KEY_DATE) ? $metadata->getInt(self::KEY_DATE) : $file->getMTime();
		$size = $metadata?->hasKey(self::KEY_SIZE) ? $metadata->getArray(self::KEY_SIZE) : [];

		return [
			'fileId' => $file->getId(),
			'name' => $file->getName(),
			'takenAt' => $takenAt,
			'width' => isset($size['width']) ? (int)$size['width'] : null,
			'height' => isset($size['height']) ? (int)$size['height'] : null,
		];
	}
}
