<?php

declare(strict_types=1);

namespace OCA\Fotobuch\Listener;

use OCA\Fotobuch\Db\BookMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private BookMapper $books,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->books->deleteByUser($event->getUser()->getUID());
		}
	}
}
