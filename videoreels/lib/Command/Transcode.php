<?php

declare(strict_types=1);

namespace OCA\VideoReels\Command;

use OCA\VideoReels\Service\TranscodeService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ videoreels:transcode [--user=alice] [--minutes=30]
 */
class Transcode extends Command {
	public function __construct(
		private TranscodeService $transcoder,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('videoreels:transcode')
			->setDescription('Create the small mobile (SD) versions of all videos now')
			->addOption('user', 'u', InputOption::VALUE_REQUIRED, 'Only this user')
			->addOption('minutes', 'm', InputOption::VALUE_REQUIRED, 'Stop after this many minutes');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$ffmpeg = $this->transcoder->getFfmpegPath();
		if ($ffmpeg === null) {
			$output->writeln('<error>ffmpeg was not found. Install it in the Nextcloud container or set it with:</error>');
			$output->writeln('  occ config:app:set videoreels ffmpeg_path --value=/usr/bin/ffmpeg');
			return 1;
		}
		$output->writeln('Using ' . $ffmpeg);

		$minutes = $input->getOption('minutes');
		$deadline = $minutes !== null ? time() + (int)$minutes * 60 : null;
		$complete = $this->transcoder->processAll(
			$deadline,
			$input->getOption('user'),
			static fn (string $line) => $output->writeln($line),
		);
		$output->writeln($complete ? '<info>Done.</info>' : '<comment>Stopped early, run again to continue.</comment>');
		return 0;
	}
}
