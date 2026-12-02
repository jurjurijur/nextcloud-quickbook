<?php

declare(strict_types=1);

namespace OCA\QuickBook\Controller;

use OCA\QuickBook\Calendar\CalendarBridge;
use OCA\QuickBook\Service\CopyRecipientsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Saves the CC/BCC fields that Quick Booking adds to the Calendar app's own
 * "Create appointment schedule" form. One-time schedules save theirs with the rest of their form.
 * Each user only changes their own schedules.
 */
class CopyRecipientsController extends CalendarUserController {
	public function __construct(
		IRequest $request,
		private CalendarBridge $calendar,
		private CopyRecipientsService $recipients,
		IUserSession $userSession,
		IAppManager $appManager,
		LoggerInterface $logger,
	) {
		parent::__construct($request, $userSession, $appManager, $logger);
	}

	/**
	 * @param int $id the Calendar's schedule id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 1200)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/recipients/{id}')]
	public function update(int $id): JSONResponse {
		return $this->respond(function (string $userId) use ($id): array {
			$recipients = $this->recipients->parse($this->request->getParam('cc'), $this->request->getParam('bcc'));
			$schedule = $this->calendar->findScheduleForUser($id, $userId);
			$this->recipients->save($schedule, $recipients);
			return ['token' => $schedule->token, ...$recipients];
		});
	}
}
