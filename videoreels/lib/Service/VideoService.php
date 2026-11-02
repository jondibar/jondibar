<?php

declare(strict_types=1);

namespace OCA\VideoReels\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;

class VideoService {
	public function __construct(
		private IRootFolder $rootFolder,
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

		usort($videos, static fn (array $a, array $b): int => [$b['mtime'], $a['path']] <=> [$a['mtime'], $b['path']]);
		return $videos;
	}
}
