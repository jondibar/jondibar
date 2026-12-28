<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Service;

use OCA\Fotobuch\Db\Book;
use OCA\Fotobuch\Db\BookMapper;
use OCA\Fotobuch\Exception\FolderNotFoundException;
use OCA\Fotobuch\Exception\InvalidInputException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;

class BookService {
	private const MAX_TITLE = 255;

	public function __construct(
		private BookMapper $books,
		private PhotoService $photos,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @return list<Book>
	 */
	public function list(string $userId): array {
		return $this->books->findAll($userId);
	}

	/**
	 * A chosen cover that has disappeared since is reported as null, so the first photo takes its place.
	 *
	 * @throws DoesNotExistException
	 */
	public function get(string $userId, int $id): Book {
		$book = $this->books->find($id, $userId);
		$cover = $book->getCoverFileId();
		if ($cover !== null && !$this->photos->isPhoto($userId, $cover)) {
			$book->setCoverFileId(null);
		}
		return $book;
	}

	/**
	 * @throws InvalidInputException
	 * @throws FolderNotFoundException
	 */
	public function create(string $userId, mixed $title, mixed $folderId, mixed $coverFileId, mixed $settings): Book {
		$book = new Book();
		$book->setUserId($userId);
		$book->setCreatedAt($this->time->getTime());
		$this->fill($book, $title, $folderId, $coverFileId, $settings);
		return $this->books->insert($book);
	}

	/**
	 * Replaces all values of the book
	 *
	 * @throws DoesNotExistException
	 * @throws InvalidInputException
	 * @throws FolderNotFoundException
	 */
	public function update(string $userId, int $id, mixed $title, mixed $folderId, mixed $coverFileId, mixed $settings): Book {
		$book = $this->books->find($id, $userId);
		$this->fill($book, $title, $folderId, $coverFileId, $settings);
		return $this->books->update($book);
	}

	/**
	 * Removes only the database entry, never a file
	 *
	 * @throws DoesNotExistException
	 */
	public function delete(string $userId, int $id): void {
		$this->books->delete($this->books->find($id, $userId));
	}

	/**
	 * @return list<Photo>
	 * @throws DoesNotExistException
	 * @throws FolderNotFoundException
	 */
	public function photos(string $userId, int $id): array {
		$book = $this->books->find($id, $userId);
		$settings = BookSettings::fromInput(json_decode($book->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		return $this->photos->find($userId, $book->getFolderId(), $settings);
	}

	/**
	 * What the shelf shows about a book. The cover is the chosen one as long as it is accessible, else the first photo.
	 *
	 * @return array{photoCount: int, coverFileId: ?int, folderPath: string}
	 * @throws DoesNotExistException
	 * @throws FolderNotFoundException
	 */
	public function summary(string $userId, int $id): array {
		$book = $this->get($userId, $id);
		$photos = $this->photos($userId, $id);
		return [
			'photoCount' => count($photos),
			'coverFileId' => $book->getCoverFileId() ?? ($photos[0] ?? null)?->fileId,
			'folderPath' => $this->photos->getFolderPath($userId, $book->getFolderId()),
		];
	}

	private function fill(Book $book, mixed $title, mixed $folderId, mixed $coverFileId, mixed $settings): void {
		$title = is_string($title) ? trim($title) : '';
		if ($title === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > self::MAX_TITLE) {
			throw new InvalidInputException('title');
		}
		if (!is_int($folderId)) {
			throw new InvalidInputException('folderId');
		}
		if ($coverFileId !== null && !is_int($coverFileId)) {
			throw new InvalidInputException('coverFileId');
		}
		$settings = BookSettings::fromInput($settings ?? []);

		// Check only what changes, so a book can be renamed even after its folder or cover has disappeared
		$userId = $book->getUserId();
		if ($folderId !== $book->getFolderId()) {
			$this->photos->getFolder($userId, $folderId);
		}
		if ($coverFileId !== null && $coverFileId !== $book->getCoverFileId() && !$this->photos->isPhoto($userId, $coverFileId)) {
			throw new InvalidInputException('coverFileId');
		}

		$book->setTitle($title);
		$book->setFolderId($folderId);
		$book->setCoverFileId($coverFileId);
		$book->setSettings(json_encode($settings, JSON_THROW_ON_ERROR));
		$book->setUpdatedAt($this->time->getTime());
	}
}
