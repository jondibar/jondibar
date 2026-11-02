<?php

declare(strict_types=1);

namespace OCA\VideoReels\Controller;

use OCA\VideoReels\AppInfo\Application;
use OCA\VideoReels\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private SettingsService $settings,
		private IInitialState $initialState,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		$userId = $this->userSession->getUser()?->getUID() ?? '';

		$this->initialState->provideInitialState('config', [
			'folder' => $this->settings->getFolder($userId),
			'shuffle' => $this->settings->getShuffle($userId),
			// Videos are streamed straight from WebDAV (supports HTTP range requests)
			'davBase' => $this->urlGenerator->linkTo('', 'remote.php') . '/dav/files/' . rawurlencode($userId),
			'apiBase' => rtrim($this->urlGenerator->linkToRoute('videoreels.page.index'), '/') . '/api',
		]);

		Util::addStyle(Application::APP_ID, 'reels');
		Util::addScript(Application::APP_ID, 'reels');

		$response = new TemplateResponse(Application::APP_ID, 'main');
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedMediaDomain("'self'");
		$csp->addAllowedMediaDomain('blob:');
		$response->setContentSecurityPolicy($csp);
		return $response;
	}
}
