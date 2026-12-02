<?php

declare(strict_types=1);

namespace OCA\QuickBook\Db;

use OCP\AppFramework\Db\Entity;

/**
 * CC and BCC addresses that get a copy of a schedule's booking confirmation email.
 *
 * Linked by the schedule's token (random, never reused) like {@see OneTimeSchedule}, so a
 * reused database id can never send another schedule's confirmations to these addresses.
 * Only the schedule's owner sees them; they are never shown on the booking page.
 *
 * @method string getToken()
 * @method void setToken(string $token)
 * @method int getConfigId()
 * @method void setConfigId(int $configId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getCc()
 * @method void setCc(string $cc)
 * @method string getBcc()
 * @method void setBcc(string $bcc)
 */
class CopyRecipients extends Entity {
	protected $token;
	protected $configId;
	protected $userId;
	/** JSON list of addresses */
	protected $cc;
	/** JSON list of addresses */
	protected $bcc;

	public function __construct() {
		$this->addType('token', 'string');
		$this->addType('configId', 'integer');
		$this->addType('userId', 'string');
		$this->addType('cc', 'string');
		$this->addType('bcc', 'string');
	}

	/**
	 * @return list<string>
	 */
	public function getCcList(): array {
		return self::decode($this->getCc());
	}

	/**
	 * @return list<string>
	 */
	public function getBccList(): array {
		return self::decode($this->getBcc());
	}

	/**
	 * @return list<string>
	 */
	private static function decode(?string $json): array {
		try {
			$list = json_decode($json ?? '[]', true, 4, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return [];
		}
		return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
	}
}
