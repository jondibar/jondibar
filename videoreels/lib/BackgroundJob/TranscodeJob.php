<?php

declare(strict_types=1);

namespace OCA\VideoReels\BackgroundJob;

use OCA\VideoReels\Service\TranscodeService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Creates mobile versions of new videos. Runs every 10 minutes with cron and
 * works at most ~8 minutes per run; the rest is picked up by the next run.
 */
class TranscodeJob extends TimedJob {
	private const MAX_RUNTIME = 8 * 60;

	public function __construct(
		ITimeFactory $time,
		private TranscodeService $transcoder,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(10 * 60);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		if (!$this->transcoder->isAvailable()) {
			return;
		}
		// only meaningful with system cron; never block an AJAX/webcron request for long
		if (PHP_SAPI !== 'cli') {
			return;
		}
		try {
			$this->transcoder->processAll(time() + self::MAX_RUNTIME);
		} catch (\Throwable $e) {
			$this->logger->error('Video Reels: transcoding job failed', ['exception' => $e]);
		}
	}
}
