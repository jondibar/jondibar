<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCA\Fotobuch\Exception\FolderNotFoundException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\ITagManager;
use OCP\IUserManager;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagNotFoundException;

/**
 * Finds, filters and sorts photos. Strictly read-only, and always through the folder of the given user.
 */
class PhotoService {
	public function __construct(
		private IRootFolder $rootFolder,
		private PhotoMetadataService $metadata,
		private PlaceService $places,
		private ITagManager $tagManager,
		private ISystemTagManager $systemTags,
		private ISystemTagObjectMapper $systemTagMapper,
		private IUserManager $userManager,
	) {
	}

	/**
	 * @throws FolderNotFoundException
	 */
	public function getFolder(string $userId, int $folderId): Folder {
		$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($folderId);
		if (!$node instanceof Folder || !$node->isReadable()) {
			throw new FolderNotFoundException();
		}
		return $node;
	}

	/**
	 * @return string Path as the user sees it, "/" for everything
	 * @throws FolderNotFoundException
	 */
	public function getFolderPath(string $userId, int $folderId): string {
		$path = $this->getFolder($userId, $folderId)->getPath();
		return $this->rootFolder->getUserFolder($userId)->getRelativePath($path) ?? '/';
	}

	public function isPhoto(string $userId, int $fileId): bool {
		$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($fileId);
		return $node !== null && self::accepts($node);
	}

	/**
	 * @return list<Photo>
	 * @throws FolderNotFoundException
	 */
	public function find(string $userId, int $folderId, BookSettings $settings): array {
		$all = $files = $this->files($userId, $folderId, $settings->recursive);

		// Cheap filters first, they save reading metadata
		if ($settings->favorites) {
			$files = self::only($files, $this->tagManager->load('files', [], false, $userId)?->getFavorites() ?: []);
		}
		if ($settings->tags !== []) {
			$files = self::only($files, $this->taggedFiles($userId, $settings->tags));
		}

		if ($settings->countries !== [] || $settings->places !== []) {
			$photos = $this->describeAt($settings, $all, $files, $userId);
		} else {
			$photos = $this->metadata->describe($files, $userId);
		}

		$photos = array_values(array_filter(
			$photos,
			static function (Photo $photo) use ($settings): bool {
				$day = substr($photo->takenAt, 0, 10);
				return ($settings->from === null || $day >= $settings->from)
					&& ($settings->to === null || $day <= $settings->to)
					&& ($settings->orientation === null || $photo->orientation() === $settings->orientation);
			},
		));
		if ($settings->sampleCount !== null) {
			$photos = PhotoSampler::pick($photos, $settings->sampleCount, $settings->sampleSeed);
		}
		self::sort($photos, $settings);
		return $photos;
	}

	/**
	 * Where the photos of a folder were taken
	 *
	 * @return array{places: list<array{id: int, name: string, country: string, count: int}>, without: int}
	 *         Most photos first, and the number of photos without a place
	 * @throws FolderNotFoundException
	 */
	public function places(string $userId, int $folderId, bool $recursive): array {
		$photos = $this->metadata->describe($this->files($userId, $folderId, $recursive), $userId);
		$located = $this->places->locate($photos);
		$places = [];
		foreach ($located as $place) {
			$places[$place->id] ??= ['id' => $place->id, 'name' => $place->name, 'country' => $place->country, 'count' => 0];
			$places[$place->id]['count']++;
		}
		usort($places, static fn (array $a, array $b): int => $b['count'] <=> $a['count'] ?: strnatcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
		return ['places' => $places, 'without' => count($photos) - count($located)];
	}

	/**
	 * @return list<File>
	 * @throws FolderNotFoundException
	 */
	private function files(string $userId, int $folderId, bool $recursive): array {
		$folder = $this->getFolder($userId, $folderId);
		$nodes = $recursive ? $folder->searchByMime('image') : $folder->getDirectoryListing();
		return array_values(array_filter($nodes, self::accepts(...)));
	}

	/**
	 * @param list<File> $all Needed to work out the place of photos without a position
	 * @param list<File> $files Those that the other filters have left
	 * @return list<Photo> of $files, only from the chosen places
	 */
	private function describeAt(BookSettings $settings, array $all, array $files, string $userId): array {
		$photos = $this->metadata->describe($all, $userId);
		$located = $this->places->locate($photos);
		$left = array_flip(array_map(static fn (File $file): int => $file->getId(), $files));
		return array_values(array_filter($photos, static function (Photo $photo) use ($settings, $located, $left): bool {
			$place = $located[$photo->fileId] ?? null;
			return $place !== null && isset($left[$photo->fileId])
				&& (in_array($place->country, $settings->countries, true) || in_array($place->id, $settings->places, true));
		}));
	}

	/**
	 * @param list<Photo> $photos
	 */
	private static function sort(array &$photos, BookSettings $settings): void {
		$sign = $settings->direction === 'desc' ? -1 : 1;
		$compare = match ($settings->sort) {
			'takenAt' => static fn (Photo $a, Photo $b): int => $a->takenAt <=> $b->takenAt,
			'name' => static fn (Photo $a, Photo $b): int => strnatcasecmp($a->name, $b->name),
			'modified' => static fn (Photo $a, Photo $b): int => $a->modified <=> $b->modified,
		};
		// The direction does not apply to ties, so these always keep their order
		usort($photos, static fn (Photo $a, Photo $b): int => $sign * $compare($a, $b)
			?: strnatcasecmp($a->name, $b->name)
			?: $a->fileId <=> $b->fileId);
	}

	private static function accepts(Node $node): bool {
		return $node instanceof File
			&& $node->isReadable()
			&& str_starts_with($node->getMimeType(), 'image/')
			&& $node->getMimeType() !== 'image/svg+xml';
	}

	/**
	 * @param list<File> $files
	 * @param array<int|string> $ids
	 * @return list<File>
	 */
	private static function only(array $files, array $ids): array {
		$ids = array_flip($ids);
		return array_values(array_filter($files, static fn (File $file): bool => isset($ids[$file->getId()])));
	}

	/**
	 * Tags that were deleted or that the user may not see match nothing.
	 *
	 * @param list<int> $tagIds
	 * @return array<string>
	 */
	private function taggedFiles(string $userId, array $tagIds): array {
		$user = $this->userManager->get($userId);
		$files = [];
		foreach ($tagIds as $tagId) {
			try {
				$tag = current($this->systemTags->getTagsByIds((string)$tagId));
				if ($tag !== false && $this->systemTags->canUserSeeTag($tag, $user)) {
					array_push($files, ...$this->systemTagMapper->getObjectIdsForTags((string)$tagId, 'files'));
				}
			} catch (TagNotFoundException) {
				continue;
			}
		}
		return array_unique($files);
	}
}
