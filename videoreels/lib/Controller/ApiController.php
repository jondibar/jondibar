<?php

declare(strict_types=1);

namespace OCA\VideoReels\Controller;

use OCA\VideoReels\AppInfo\Application;
use OCA\VideoReels\Http\RangeStreamResponse;
use OCA\VideoReels\Service\SettingsService;
use OCA\VideoReels\Service\TranscodeService;
use OCA\VideoReels\Service\VideoService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\NotFoundResponse;
use OCP\AppFramework\Http\Response;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\ISession;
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
		private TranscodeService $transcoder,
		private IRootFolder $rootFolder,
		private ISession $session,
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
		$this->settings->registerUser($userId);

		// status of the small mobile versions
		$stored = $this->transcoder->getStoredNames();
		$ready = 0;
		foreach ($list as &$video) {
			$video['mobile'] = TranscodeService::statusFor($video['id'], $video['etag'], $stored);
			if ($video['mobile'] === TranscodeService::STATUS_READY || $video['mobile'] === TranscodeService::STATUS_ORIGINAL) {
				$ready++;
			}
		}
		unset($video);

		return new JSONResponse([
			'folder' => $folder,
			'videos' => $list,
			'mobile' => [
				'available' => $this->transcoder->isAvailable(),
				'ready' => $ready,
				'total' => count($list),
			],
		]);
	}

	/**
	 * Stream the small mobile (SD) version of a video. Range requests are supported.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/api/mobile/{fileId}', requirements: ['fileId' => '\d+'])]
	public function mobile(int $fileId): Response {
		$userId = $this->userId();
		$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($fileId);
		if (!$node instanceof File || !$node->isReadable()) {
			return new NotFoundResponse();
		}
		$mobile = $this->transcoder->getMobileFile($node);
		if ($mobile === null) {
			return new NotFoundResponse();
		}
		$stream = $mobile->read();
		if (!is_resource($stream)) {
			return new NotFoundResponse();
		}
		// release the session lock so other requests (next video, API) are not blocked
		$this->session->close();
		return new RangeStreamResponse(
			$stream,
			$mobile->getSize(),
			'video/mp4',
			$this->request->getHeader('Range'),
			$node->getEtag(),
		);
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
