<?php

declare(strict_types=1);

namespace OCA\Shopping_List\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Scan corrections: how names on a list's photos were misread and what they
 * were meant to be, shared by the people who chose to share theirs with that
 * list. One row per list and misreading. read_key is the misread name trimmed
 * and lower-cased, as for photos and amounts.
 */
class Version1018Date20261230000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('shopping_list_scanfix')) {
			return null;
		}

		$table = $schema->createTable('shopping_list_scanfix');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('list_id', Types::INTEGER, [
			'notnull' => true,
			'unsigned' => true,
		]);
		$table->addColumn('read_key', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);
		$table->addColumn('read_as', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);
		$table->addColumn('meant', Types::STRING, [
			'notnull' => true,
			'length' => 255,
		]);
		$table->addColumn('updated_at', Types::DATETIME, [
			'notnull' => true,
		]);
		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['list_id', 'read_key'], 'sl_scanfix_uq');

		return $schema;
	}
}
