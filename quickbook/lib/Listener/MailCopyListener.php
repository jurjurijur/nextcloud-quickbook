<?php

declare(strict_types=1);

namespace OCA\QuickBook\Listener;

use OCA\QuickBook\AppInfo\Application;
use OCA\QuickBook\Service\PendingCopies;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Mail\Events\BeforeMessageSent;
use Psr\Log\LoggerInterface;

/**
 * Adds the CC and BCC addresses noted by {@see ConfirmationCopyListener} to the Calendar's
 * confirmation email, just before Nextcloud sends it.
 *
 * Runs for every email Nextcloud sends: it needs nothing but the noted addresses, does
 * nothing when there are none, and anything unexpected only means no copy.
 *
 * @template-implements IEventListener<Event>
 */
class MailCopyListener implements IEventListener {
	public function __construct(
		private PendingCopies $pending,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		if (!$event instanceof BeforeMessageSent) {
			return;
		}
		try {
			$missing = $this->pending->addToMessage($event->getMessage());
			if ($missing !== []) {
				$this->logger->warning('Quick Booking could not add CC/BCC to a booking confirmation: the email has no ' . implode('(), ', $missing) . '()', ['app' => Application::APP_ID]);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Quick Booking could not add CC/BCC to a booking confirmation', ['app' => Application::APP_ID, 'exception' => $e]);
		}
	}
}
