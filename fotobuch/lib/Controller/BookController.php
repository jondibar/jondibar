<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Controller;

use OCA\Fotobuch\AppInfo\Application;
use OCA\Fotobuch\Exception\FolderNotFoundException;
use OCA\Fotobuch\Exception\InvalidInputException;
use OCA\Fotobuch\Service\BookService;
use OCA\Fotobuch\Service\BookSettings;
use OCA\Fotobuch\Service\PhotoService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Errors: 400 {error: "invalid", field}, 404 {error: "book"} and 404 {error: "folder"}.
 */
class BookController extends Controller {
	public function __construct(
		IRequest $request,
		private BookService $books,
		private PhotoService $photos,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/books')]
	public function index(): JSONResponse {
		return $this->answer(fn (string $userId): array => $this->books->list($userId));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/books')]
	public function create(mixed $title = null, mixed $folderId = null, mixed $coverFileId = null, mixed $settings = null): JSONResponse {
		return $this->answer(
			fn (string $userId) => $this->books->create($userId, $title, $folderId, $coverFileId, $settings),
			Http::STATUS_CREATED,
		);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/books/{id}', requirements: ['id' => '\d+'])]
	public function show(int $id): JSONResponse {
		return $this->answer(fn (string $userId) => $this->books->get($userId, $id));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/books/{id}', requirements: ['id' => '\d+'])]
	public function update(int $id, mixed $title = null, mixed $folderId = null, mixed $coverFileId = null, mixed $settings = null): JSONResponse {
		return $this->answer(fn (string $userId) => $this->books->update($userId, $id, $title, $folderId, $coverFileId, $settings));
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/books/{id}', requirements: ['id' => '\d+'])]
	public function destroy(int $id): JSONResponse {
		return $this->answer(function (string $userId) use ($id): array {
			$this->books->delete($userId, $id);
			return [];
		});
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/books/{id}/photos', requirements: ['id' => '\d+'])]
	public function photos(int $id): JSONResponse {
		return $this->answer(fn (string $userId): array => $this->books->photos($userId, $id));
	}

	/** Cover, number of photos and folder path, separate because it has to look at all photos */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/books/{id}/summary', requirements: ['id' => '\d+'])]
	public function summary(int $id): JSONResponse {
		return $this->answer(fn (string $userId): array => $this->books->summary($userId, $id));
	}

	/** Same list for settings that are not saved yet */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/preview-list')]
	public function previewList(mixed $folderId = null, mixed $settings = null): JSONResponse {
		return $this->answer(function (string $userId) use ($folderId, $settings): array {
			if (!is_int($folderId)) {
				throw new InvalidInputException('folderId');
			}
			return $this->photos->find($userId, $folderId, BookSettings::fromInput($settings ?? []));
		});
	}

	/** Places in a folder to choose from */
	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'POST', url: '/api/places')]
	public function places(mixed $folderId = null, mixed $recursive = true): JSONResponse {
		return $this->answer(function (string $userId) use ($folderId, $recursive): array {
			if (!is_int($folderId)) {
				throw new InvalidInputException('folderId');
			}
			if (!is_bool($recursive)) {
				throw new InvalidInputException('recursive');
			}
			return $this->photos->places($userId, $folderId, $recursive);
		});
	}

	/**
	 * @param callable(string): (array|\JsonSerializable) $action
	 */
	private function answer(callable $action, int $status = Http::STATUS_OK): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}
		try {
			return new JSONResponse($action($this->userId), $status);
		} catch (InvalidInputException $e) {
			return new JSONResponse(['error' => 'invalid', 'field' => $e->field], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'book'], Http::STATUS_NOT_FOUND);
		} catch (FolderNotFoundException) {
			return new JSONResponse(['error' => 'folder'], Http::STATUS_NOT_FOUND);
		}
	}
}
