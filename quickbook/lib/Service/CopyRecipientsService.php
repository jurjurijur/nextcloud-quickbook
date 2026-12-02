<?php

declare(strict_types=1);

namespace OCA\QuickBook\Service;

use OCA\QuickBook\Calendar\Schedule;
use OCA\QuickBook\Db\CopyRecipients;
use OCA\QuickBook\Db\CopyRecipientsMapper;
use OCA\QuickBook\Exception\ValidationException;
use OCP\DB\Exception as DbException;
use OCP\IL10N;
use OCP\Mail\IMailer;

/**
 * CC and BCC addresses of a schedule: they get a copy of the booking confirmation email that
 * the Calendar app sends to the person who booked. Set by the schedule's owner in the Calendar
 * app, never shown on the booking page.
 *
 * The copy is the Calendar's own email: {@see self::bookingStarted()} notes the booking when
 * the Calendar confirms it, {@see PendingCopies} adds the addresses to the email to that
 * person just before Nextcloud sends it.
 */
class CopyRecipientsService {
	/** Per field, so a schedule can not be turned into a mailing list */
	public const MAX_ADDRESSES = 10;
	private const MAX_ADDRESS_LENGTH = 254;
	/** More entries than this are refused unread: room for doubles and empty entries, not for a flood */
	private const MAX_ENTRIES = 5 * self::MAX_ADDRESSES;

	public function __construct(
		private CopyRecipientsMapper $mapper,
		private PendingCopies $pending,
		private IMailer $mailer,
		private IL10N $l,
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
		if ($row !== null) {
			$this->mapper->update($this->fill($row, $schedule, $recipients));
			return;
		}
		try {
			$this->mapper->insert($this->fill(new CopyRecipients(), $schedule, $recipients));
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			// Saved from two windows at once: the other one made the row first, this one is the latest
			$row = $this->mapper->findByToken($schedule->token);
			if ($row === null) {
				throw $e;
			}
			$this->mapper->update($this->fill($row, $schedule, $recipients));
		}
	}

	/**
	 * @param array{cc: list<string>, bcc: list<string>} $recipients
	 */
	private function fill(CopyRecipients $row, Schedule $schedule, array $recipients): CopyRecipients {
		$row->setToken($schedule->token);
		$row->setConfigId($schedule->id);
		$row->setUserId($schedule->userId);
		$row->setCc(json_encode($recipients['cc'], JSON_THROW_ON_ERROR));
		$row->setBcc(json_encode($recipients['bcc'], JSON_THROW_ON_ERROR));
		return $row;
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
		$this->pending->set($booker, $others($recipients['cc']), $others($recipients['bcc']));
	}

	/**
	 * @return list<string>
	 * @throws ValidationException
	 */
	private function parseList(string $field, mixed $value, string $message): array {
		if ($value === null || $value === '') {
			return [];
		}
		$tooMany = $this->l->n('You can enter at most %n address', 'You can enter at most %n addresses', self::MAX_ADDRESSES);
		// Size first, so a huge list costs nothing: every check below is per entry
		if (is_string($value)) {
			if (strlen($value) > self::MAX_ENTRIES * (self::MAX_ADDRESS_LENGTH + 2)) {
				throw new ValidationException($field, $tooMany);
			}
			$value = preg_split('/[,;\s]+/u', $value) ?: [];
		}
		if (!is_array($value) || !array_is_list($value)) {
			throw new ValidationException($field, $message);
		}
		if (count($value) > self::MAX_ENTRIES) {
			throw new ValidationException($field, $tooMany);
		}
		$result = [];
		foreach ($value as $address) {
			if (!is_string($address) || strlen($address) > 2 * self::MAX_ADDRESS_LENGTH) {
				throw new ValidationException($field, $message);
			}
			$address = Input::singleLine($address);
			if ($address === '') {
				continue;
			}
			if (strlen($address) > self::MAX_ADDRESS_LENGTH) {
				throw new ValidationException($field, $message);
			}
			$result[mb_strtolower($address)] ??= $address;
		}
		if (count($result) > self::MAX_ADDRESSES) {
			throw new ValidationException($field, $tooMany);
		}
		// The costly check last, on at most MAX_ADDRESSES entries
		foreach ($result as $address) {
			if (!$this->mailer->validateMailAddress($address)) {
				throw new ValidationException($field, $message);
			}
		}
		return array_values($result);
	}
}
