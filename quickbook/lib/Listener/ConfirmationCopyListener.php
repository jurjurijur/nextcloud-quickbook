<?php

declare(strict_types=1);

namespace OCA\QuickBook\Listener;

use OCA\QuickBook\AppInfo\Application;
use OCA\QuickBook\Calendar\CalendarBridge;
use OCA\QuickBook\Service\CopyRecipientsService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Mail\Events\BeforeMessageSent;
use Psr\Log\LoggerInterface;

/**
 * Sends the booking confirmation email also to the schedule's CC and BCC addresses:
 * notes the booking when the Calendar confirms it, then adds the addresses to the Calendar's
 * email to the person who booked. Covers Quick Booking and the Calendar's own booking page.
 *
 * Runs inside the Calendar's booking and Nextcloud's mail code: anything unexpected only
 * means no copy, never a failed booking or email.
 *
 * @template-implements IEventListener<Event>
 */
class ConfirmationCopyListener implements IEventListener {
	public function __construct(
		private CalendarBridge $calendar,
		private CopyRecipientsService $recipients,
		private LoggerInterface $logger,
	) {
	}

	public function handle(Event $event): void {
		try {
			if ($event instanceof BeforeMessageSent) {
				$this->recipients->addToMessage($event->getMessage());
				return;
			}
			$booking = $this->calendar->bookingFromEvent($event);
			if ($booking !== null && $booking['email'] !== null) {
				$this->recipients->bookingStarted($booking['token'], $booking['email']);
			}
		} catch (\Throwable $e) {
			$this->logger->warning('Quick Booking could not add CC/BCC to a booking confirmation', ['app' => Application::APP_ID, 'exception' => $e]);
		}
	}
}
