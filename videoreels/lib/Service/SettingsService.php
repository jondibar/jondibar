<?php

declare(strict_types=1);

namespace OCA\VideoReels\Service;

use OCA\VideoReels\AppInfo\Application;
use OCP\Config\IUserConfig;
use OCP\IAppConfig;

/**
 * Per-user settings (folder + shuffle preference).
 */
class SettingsService {
	public function __construct(
		private IUserConfig $userConfig,
		private IAppConfig $appConfig,
	) {
	}

	public function getFolder(string $userId): string {
		return $this->userConfig->getValueString($userId, Application::APP_ID, 'folder', '');
	}

	public function setFolder(string $userId, string $folder): void {
		$this->userConfig->setValueString($userId, Application::APP_ID, 'folder', $folder);
		$this->registerUser($userId);
	}

	/** Remember the user for the background transcoding. */
	public function registerUser(string $userId): void {
		$users = $this->getUsers();
		if (!in_array($userId, $users, true)) {
			$users[] = $userId;
			$this->appConfig->setValueString(Application::APP_ID, 'users', json_encode($users));
		}
	}

	/**
	 * Users that configured a folder (used by the transcoding job).
	 *
	 * @return list<string>
	 */
	public function getUsers(): array {
		$users = json_decode($this->appConfig->getValueString(Application::APP_ID, 'users', '[]'), true);
		return is_array($users) ? array_values(array_filter($users, 'is_string')) : [];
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
