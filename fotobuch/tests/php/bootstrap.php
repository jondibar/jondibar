<?php

declare(strict_types=1);

/*
 * The tests run inside the test Nextcloud, with its database and file storage:
 * npm run test:php
 */
require_once '/var/www/html/lib/base.php';
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../dev/exif.php';

\OCP\Server::get(\OCP\App\IAppManager::class)->loadApps();
