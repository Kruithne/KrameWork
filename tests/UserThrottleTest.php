<?php
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SchemaManager;
	use KrameWork\Users\Schema\DatabaseType;
	use KrameWork\Users\UserThrottle;

	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SchemaManager.php');
	require_once(__DIR__ . '/../src/Users/Schema/DatabaseType.php');
	require_once(__DIR__ . '/../src/Users/UserThrottle.php');

	class UserThrottleTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that forgive() does not take the count below zero, so later attempts are not given extra room.
		 */
		public function testForgiveDoesNotGoBelowZero() {
			$throttle = $this->createThrottle();
			$throttle->hit('login', 'foo', 1, 60);
			$throttle->forgive('login', 'foo');
			$throttle->forgive('login', 'foo');

			$this->assertTrue($throttle->hit('login', 'foo', 1, 60));
			$this->assertFalse($throttle->hit('login', 'foo', 1, 60));
		}

		/**
		 * Test that a new counter deletes the expired counters, so the table does not grow without limit.
		 */
		public function testNewCounterDeletesExpiredCounters() {
			$throttle = $this->createThrottle();
			$throttle->hit('login', 'foo', 1, 0);
			$throttle->hit('login', 'bar', 1, 60);

			$this->assertSame(1, (int) $this->db->getValue('SELECT COUNT(*) FROM user_throttles'));
		}

		/**
		 * Create a throttle on a new in-memory database.
		 * @return UserThrottle
		 */
		private function createThrottle(): UserThrottle {
			$db = $this->db = new Database(new ConnectionString('sqlite::memory:'), Database::DB_DRIVER_PDO);
			(new SchemaManager($db))->update('users', DatabaseType::SQLITE->getSchemaDirectory());
			return new UserThrottle($db);
		}

		private Database $db;
	}
