<?php
	namespace KrameWork\Users\Schema;

	use KrameWork\Database\Schema\TableVersion;

	require_once(__DIR__ . '/UserManagedTable.php');
	require_once(__DIR__ . '/../../Database/Schema/TableVersion.php');

	/**
	 * Class UserThrottlesTable
	 * Managed table for the attempt counters of UserThrottle.
	 *
	 * @package KrameWork\Users\Schema
	 */
	class UserThrottlesTable extends UserManagedTable
	{
		/**
		 * Returns the name of the table.
		 *
		 * @api getName
		 * @return string
		 */
		public function getName(): string {
			return 'user_throttles';
		}

		/**
		 * Returns the revisions of the table.
		 *
		 * @api versionLog
		 * @return TableVersion[]
		 */
		public function versionLog(): array {
			return [
				new TableVersion(1, [
					'CREATE TABLE user_throttles (throttle_key VARCHAR(64) NOT NULL PRIMARY KEY, hits INTEGER NOT NULL, expires BIGINT NOT NULL)',
					'CREATE INDEX user_throttles_expires ON user_throttles (expires)'
				])
			];
		}
	}
