<?php

declare(strict_types=1);

namespace OCA\QuickBook\Controller;

use OCA\QuickBook\AppInfo\Application;
use OCA\QuickBook\Exception\CalendarUnavailableException;
use OCA\QuickBook\Exception\ScheduleNotFoundException;
use OCA\QuickBook\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Base of the JSON endpoints behind what Quick Booking adds to the Calendar app's page:
 * for logged-in users who may use the Calendar app, with the same answers for the same problems.
 */
abstract class CalendarUserController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IAppManager $appManager,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param callable(string): array<string, mixed> $action gets the user id
	 */
	protected function respond(callable $action, int $status = Http::STATUS_OK): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'not_logged_in'], Http::STATUS_UNAUTHORIZED);
		}
		// The Calendar app can be limited to groups: its schedules are not for users outside them
		if (!$this->appManager->isEnabledForUser('calendar', $user)) {
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_FORBIDDEN);
		}
		try {
			return new JSONResponse($action($user->getUID()), $status);
		} catch (ValidationException $e) {
			return new JSONResponse(['error' => 'invalid', 'field' => $e->getField(), 'message' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (ScheduleNotFoundException) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		} catch (CalendarUnavailableException) {
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		} catch (\Throwable $e) {
			$this->logger->error('Quick Booking request from the Calendar page failed: ' . static::class, ['app' => Application::APP_ID, 'exception' => $e]);
			return new JSONResponse(['error' => 'temporary'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
