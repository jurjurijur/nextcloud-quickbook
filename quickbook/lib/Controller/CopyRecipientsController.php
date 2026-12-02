<?php

declare(strict_types=1);

namespace OCA\QuickBook\Controller;

use OCA\QuickBook\AppInfo\Application;
use OCA\QuickBook\Calendar\CalendarBridge;
use OCA\QuickBook\Exception\CalendarUnavailableException;
use OCA\QuickBook\Exception\ScheduleNotFoundException;
use OCA\QuickBook\Exception\ValidationException;
use OCA\QuickBook\Service\CopyRecipientsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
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
class CopyRecipientsController extends Controller {
	public function __construct(
		IRequest $request,
		private CalendarBridge $calendar,
		private CopyRecipientsService $recipients,
		private IUserSession $userSession,
		private IAppManager $appManager,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param int $id the Calendar's schedule id
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 1200)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/v1/recipients/{id}')]
	public function update(int $id): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not_logged_in'], Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->appManager->isEnabledForUser('calendar', $user)) {
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_FORBIDDEN);
		}
		try {
			$recipients = $this->recipients->parse($this->request->getParam('cc'), $this->request->getParam('bcc'));
			$schedule = $this->calendar->findScheduleForUser($id, $user->getUID());
			$this->recipients->save($schedule, $recipients);
			return new JSONResponse(['token' => $schedule->token, ...$recipients]);
		} catch (ValidationException $e) {
			return new JSONResponse(['error' => 'invalid', 'field' => $e->getField(), 'message' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (ScheduleNotFoundException) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		} catch (CalendarUnavailableException) {
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		} catch (\Throwable $e) {
			$this->logger->error('Quick Booking could not save CC/BCC addresses', ['app' => Application::APP_ID, 'exception' => $e]);
			return new JSONResponse(['error' => 'temporary'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
