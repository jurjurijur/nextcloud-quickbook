<?php

declare(strict_types=1);

namespace OCA\QuickBook\Service;

/**
 * CC and BCC addresses waiting for the confirmation email of a booking in this request.
 *
 * Kept apart from everything else and without dependencies: it is loaded for every email
 * Nextcloud sends, so it must never be a reason for one to fail.
 */
class PendingCopies {
	/**
	 * What is used of Nextcloud's email message. The getters are not part of the public
	 * OCP\Mail\IMessage: the self-check reports when they are gone.
	 */
	public const MESSAGE_METHODS = ['getTo', 'getCc', 'getBcc', 'setCc', 'setBcc'];

	/** @var array<string, array{cc: list<string>, bcc: list<string>}> booker's address (lower case) => copies */
	private array $pending = [];

	/**
	 * The Calendar is confirming a booking: its confirmation email to $booker follows in this request.
	 *
	 * @param list<string> $cc
	 * @param list<string> $bcc
	 */
	public function set(string $booker, array $cc, array $bcc): void {
		$booker = mb_strtolower(trim($booker));
		if ($cc === [] && $bcc === []) {
			unset($this->pending[$booker]);
			return;
		}
		$this->pending[$booker] = ['cc' => $cc, 'bcc' => $bcc];
	}

	/**
	 * @return list<string> methods from {@see self::MESSAGE_METHODS} this message does not have
	 */
	public static function missingMethods(object $message): array {
		return array_values(array_filter(self::MESSAGE_METHODS, static fn (string $method): bool => !method_exists($message, $method)));
	}

	/**
	 * Adds the copies to the confirmation email of a booking: the first email of this request
	 * addressed only to the person who booked. Changes nothing in any other email.
	 *
	 * @return list<string> missing methods when a copy could not be added, else empty
	 */
	public function addToMessage(object $message): array {
		if ($this->pending === []) {
			return [];
		}
		$missing = self::missingMethods($message);
		if ($missing !== []) {
			return $missing;
		}
		$to = self::addresses($message->getTo());
		if (count($to) !== 1 || $message->getCc() !== [] || $message->getBcc() !== []) {
			return [];
		}
		$booker = mb_strtolower($to[0]);
		$recipients = $this->pending[$booker] ?? null;
		if ($recipients === null) {
			return [];
		}
		unset($this->pending[$booker]);
		if ($recipients['cc'] !== []) {
			$message->setCc($recipients['cc']);
		}
		if ($recipients['bcc'] !== []) {
			$message->setBcc($recipients['bcc']);
		}
		return [];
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
}
