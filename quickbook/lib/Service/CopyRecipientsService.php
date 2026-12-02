<?php

declare(strict_types=1);

namespace OCA\QuickBook\Service;

use OCA\QuickBook\AppInfo\Application;
use OCA\QuickBook\Calendar\Schedule;
use OCA\QuickBook\Db\CopyRecipients;
use OCA\QuickBook\Db\CopyRecipientsMapper;
use OCA\QuickBook\Exception\ValidationException;
use OCP\IL10N;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

/**
 * CC and BCC addresses of a schedule: they get a copy of the booking confirmation email that
 * the Calendar app sends to the person who booked. Set by the schedule's owner in the Calendar
 * app, never shown on the booking page.
 *
 * The copy is the Calendar's own email: {@see self::bookingStarted()} remembers the booking
 * when the Calendar confirms it, {@see self::addToMessage()} adds the addresses to the email
 * to that person just before Nextcloud sends it.
 */
class CopyRecipientsService {
	/** Per field, so a schedule can not be turned into a mailing list */
	public const MAX_ADDRESSES = 10;
	private const MAX_ADDRESS_LENGTH = 254;

	/** @var array<string, array{cc: list<string>, bcc: list<string>}> booker's address (lower case) => copies, this request only */
	private array $pending = [];

	public function __construct(
		private CopyRecipientsMapper $mapper,
		private IMailer $mailer,
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Checks and cleans the addresses sent by the form.
	 *
	 * @return array{cc: list<string>, bcc: list<string>}
	 * @throws ValidationException
	 */
	public function parse(mixed $cc, mixed $bcc): array {
		$cc = $this->parseList('cc', $cc, $this->l->t('Please enter valid CC email addresses, separated by commas'));
		$bcc = $this->parseList('bcc', $bcc, $this->l->t('Please enter valid BCC email addresses, separated by commas'));
		// One copy per address is enough
		$inCc = array_map('mb_strtolower', $cc);
		$bcc = array_values(array_filter($bcc, static fn (string $address): bool => !in_array(mb_strtolower($address), $inCc, true)));
		return ['cc' => $cc, 'bcc' => $bcc];
	}

	/**
	 * @return array{cc: list<string>, bcc: list<string>}
	 */
	public function forToken(string $token): array {
		$row = $this->mapper->findByToken($token);
		return $row === null ? ['cc' => [], 'bcc' => []] : ['cc' => $row->getCcList(), 'bcc' => $row->getBccList()];
	}

	/**
	 * Addresses of all schedules of the user, by token. Forgets those of schedules that no longer exist.
	 *
	 * @param list<string> $existingTokens tokens of all the user's schedules
	 * @return array<string, array{cc: list<string>, bcc: list<string>}>
	 */
	public function listForUser(string $userId, array $existingTokens): array {
		$result = [];
		foreach ($this->mapper->findAllForUser($userId) as $row) {
			if (!in_array($row->getToken(), $existingTokens, true)) {
				// Deleted in the Calendar app
				$this->mapper->delete($row);
				continue;
			}
			$result[$row->getToken()] = ['cc' => $row->getCcList(), 'bcc' => $row->getBccList()];
		}
		return $result;
	}

	/**
	 * @param array{cc: list<string>, bcc: list<string>} $recipients from {@see self::parse()}
	 */
	public function save(Schedule $schedule, array $recipients): void {
		$row = $this->mapper->findByToken($schedule->token);
		if ($recipients['cc'] === [] && $recipients['bcc'] === []) {
			if ($row !== null) {
				$this->mapper->delete($row);
			}
			return;
		}
		$isNew = $row === null;
		$row ??= new CopyRecipients();
		$row->setToken($schedule->token);
		$row->setConfigId($schedule->id);
		$row->setUserId($schedule->userId);
		$row->setCc(json_encode($recipients['cc'], JSON_THROW_ON_ERROR));
		$row->setBcc(json_encode($recipients['bcc'], JSON_THROW_ON_ERROR));
		$isNew ? $this->mapper->insert($row) : $this->mapper->update($row);
	}

	public function deleteForToken(string $token): void {
		$row = $this->mapper->findByToken($token);
		if ($row !== null) {
			$this->mapper->delete($row);
		}
	}

	public function deleteForUser(string $userId): void {
		$this->mapper->deleteForUser($userId);
	}

	/**
	 * The Calendar is confirming a booking: its confirmation email to $email follows in this request.
	 */
	public function bookingStarted(string $token, string $email): void {
		$recipients = $this->forToken($token);
		$booker = mb_strtolower(trim($email));
		// The person who booked gets the email anyway
		$others = static fn (array $list): array => array_values(array_filter($list, static fn (string $address): bool => mb_strtolower($address) !== $booker));
		$recipients = ['cc' => $others($recipients['cc']), 'bcc' => $others($recipients['bcc'])];
		if ($recipients['cc'] === [] && $recipients['bcc'] === []) {
			unset($this->pending[$booker]);
			return;
		}
		$this->pending[$booker] = $recipients;
	}

	/**
	 * Adds the copies to the confirmation email of a booking announced by {@see self::bookingStarted()}:
	 * the first email of this request addressed only to the person who booked. Changes nothing else.
	 *
	 * @param object $message Nextcloud's message, read through the getters of its implementation
	 */
	public function addToMessage(object $message): void {
		if ($this->pending === []) {
			return;
		}
		foreach (['getTo', 'getCc', 'getBcc', 'setCc', 'setBcc'] as $method) {
			if (!method_exists($message, $method)) {
				$this->logger->warning('Quick Booking could not add CC/BCC to a booking confirmation: the email has no ' . $method . '()', ['app' => Application::APP_ID]);
				return;
			}
		}
		$to = self::addresses($message->getTo());
		if (count($to) !== 1 || $message->getCc() !== [] || $message->getBcc() !== []) {
			return;
		}
		$booker = mb_strtolower($to[0]);
		$recipients = $this->pending[$booker] ?? null;
		if ($recipients === null) {
			return;
		}
		unset($this->pending[$booker]);
		if ($recipients['cc'] !== []) {
			$message->setCc($recipients['cc']);
		}
		if ($recipients['bcc'] !== []) {
			$message->setBcc($recipients['bcc']);
		}
	}

	/**
	 * @return list<string> addresses of a recipient list like ['a@b.c', 'd@e.f' => 'Name']
	 */
	private static function addresses(mixed $list): array {
		if (!is_array($list)) {
			return [];
		}
		$result = [];
		foreach ($list as $key => $value) {
			$address = is_string($key) ? $key : $value;
			if (is_string($address)) {
				$result[] = trim($address);
			}
		}
		return $result;
	}

	/**
	 * @return list<string>
	 * @throws ValidationException
	 */
	private function parseList(string $field, mixed $value, string $message): array {
		if ($value === null || $value === '') {
			return [];
		}
		if (is_string($value)) {
			$value = preg_split('/[,;\s]+/u', $value) ?: [];
		}
		if (!is_array($value) || !array_is_list($value)) {
			throw new ValidationException($field, $message);
		}
		$result = [];
		foreach ($value as $address) {
			if (!is_string($address)) {
				throw new ValidationException($field, $message);
			}
			$address = Input::singleLine($address);
			if ($address === '') {
				continue;
			}
			if (strlen($address) > self::MAX_ADDRESS_LENGTH || !$this->mailer->validateMailAddress($address)) {
				throw new ValidationException($field, $message);
			}
			$result[mb_strtolower($address)] ??= $address;
		}
		if (count($result) > self::MAX_ADDRESSES) {
			throw new ValidationException($field, $this->l->n('You can enter at most %n address', 'You can enter at most %n addresses', self::MAX_ADDRESSES));
		}
		return array_values($result);
	}
}
