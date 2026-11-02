<?php

declare(strict_types=1);

namespace OCA\VideoReels\Service;

use OCA\VideoReels\AppInfo\Application;
use OCP\Config\IUserConfig;

/**
 * Per-user settings (folder + shuffle preference).
 */
class SettingsService {
	public function __construct(
		private IUserConfig $userConfig,
	) {
	}

	public function getFolder(string $userId): string {
		return $this->userConfig->getValueString($userId, Application::APP_ID, 'folder', '');
	}

	public function setFolder(string $userId, string $folder): void {
		$this->userConfig->setValueString($userId, Application::APP_ID, 'folder', $folder);
	}

	public function getShuffle(string $userId): bool {
		return $this->userConfig->getValueBool($userId, Application::APP_ID, 'shuffle', false);
	}

	public function setShuffle(string $userId, bool $shuffle): void {
		$this->userConfig->setValueBool($userId, Application::APP_ID, 'shuffle', $shuffle);
	}

	/**
	 * Normalise a user supplied path: leading slash, no trailing slash,
	 * no empty / "." / ".." segments.
	 */
	public static function normalizePath(string $path): ?string {
		$parts = [];
		foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				return null;
			}
			$parts[] = $segment;
		}
		return '/' . implode('/', $parts);
	}
}
