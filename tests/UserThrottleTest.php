<?php
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SQLiteMetaTable;
	use KrameWork\Users\Schema\UserThrottlesTable;
	use KrameWork\Users\UserThrottle;

	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SQLiteMetaTable.php');
	require_once(__DIR__ . '/../src/Users/UserThrottle.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserThrottlesTable.php');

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
			(new UserThrottlesTable($db, new SQLiteMetaTable($db)))->create();
			return new UserThrottle($db);
		}

		private Database $db;
	}
