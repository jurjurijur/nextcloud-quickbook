<?php

declare(strict_types=1);

namespace OCA\QuickBook\Migration;

use Closure;
use OCA\QuickBook\Db\CopyRecipientsMapper;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * CC and BCC addresses for the booking confirmation email of a Calendar schedule.
 */
class Version000700Date20261202000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable(CopyRecipientsMapper::TABLE)) {
			return null;
		}

		$table = $schema->createTable(CopyRecipientsMapper::TABLE);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		// Same lengths as the Calendar's own columns
		$table->addColumn('token', Types::STRING, ['notnull' => true, 'length' => 128]);
		$table->addColumn('config_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('cc', Types::TEXT, ['notnull' => true]);
		$table->addColumn('bcc', Types::TEXT, ['notnull' => true]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['token'], 'quickbook_recipients_token');
		$table->addIndex(['user_id'], 'quickbook_recipients_user');
		return $schema;
	}
}
