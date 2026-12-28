<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Controller;

use OCA\Fotobuch\AppInfo\Application;
use OCA\Fotobuch\Service\PhotoService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use OCP\IRequest;

/**
 * Stage 1 only: serves one fixed folder. Replaced by the book API in stage 2.
 */
class PrototypeController extends Controller {
	private const FOLDER = 'Fotobuch-Test';

	public function __construct(
		IRequest $request,
		private PhotoService $photos,
		private ?string $userId,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/prototype/photos')]
	public function photos(): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}
		try {
			$photos = $this->photos->listFolder($this->userId, self::FOLDER);
		} catch (NotFoundException) {
			return new JSONResponse(['folder' => self::FOLDER], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['title' => self::FOLDER, 'photos' => $photos]);
	}
}
