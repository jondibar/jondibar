<?php

declare(strict_types=1);

namespace OCA\VideoReels\Controller;

use OCA\VideoReels\AppInfo\Application;
use OCA\VideoReels\Service\SettingsService;
use OCA\VideoReels\Service\VideoService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IRequest;
use OCP\IUserSession;

class ApiController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private SettingsService $settings,
		private VideoService $videos,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function userId(): string {
		return $this->userSession->getUser()?->getUID() ?? '';
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/videos')]
	public function videos(): JSONResponse {
		$userId = $this->userId();
		$folder = $this->settings->getFolder($userId);
		if ($folder === '') {
			return new JSONResponse(['error' => 'no_folder'], Http::STATUS_PRECONDITION_FAILED);
		}
		try {
			$list = $this->videos->listVideos($userId, $folder);
		} catch (NotFoundException|NotPermittedException) {
			return new JSONResponse(['error' => 'folder_not_found', 'folder' => $folder], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse(['folder' => $folder, 'videos' => $list]);
	}

	#[NoAdminRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/api/settings')]
	public function saveSettings(?string $folder = null, ?bool $shuffle = null): JSONResponse {
		$userId = $this->userId();

		if ($folder !== null) {
			$normalized = SettingsService::normalizePath($folder);
			if ($normalized === null) {
				return new JSONResponse(['error' => 'invalid_path'], Http::STATUS_BAD_REQUEST);
			}
			try {
				$this->videos->getFolder($userId, $normalized);
			} catch (NotFoundException|NotPermittedException) {
				return new JSONResponse(['error' => 'folder_not_found', 'folder' => $normalized], Http::STATUS_NOT_FOUND);
			}
			$this->settings->setFolder($userId, $normalized);
		}

		if ($shuffle !== null) {
			$this->settings->setShuffle($userId, $shuffle);
		}

		return new JSONResponse([
			'folder' => $this->settings->getFolder($userId),
			'shuffle' => $this->settings->getShuffle($userId),
		]);
	}
}
