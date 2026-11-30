<?php

	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SchemaManager;

	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SchemaManager.php');

	class SchemaManagerTest extends \PHPUnit\Framework\TestCase
	{
		private Database $db;
		private string $dir;

		/**
		 * Create an in-memory database and an empty revision directory.
		 */
		protected function setUp(): void {
			$this->db = new Database(new ConnectionString('sqlite::memory:'), Database::DB_DRIVER_PDO);
			$this->dir = sys_get_temp_dir() . '/kw_schema_' . uniqid();
			mkdir($this->dir);
		}

		/**
		 * Remove the revision directory.
		 */
		protected function tearDown(): void {
			array_map('unlink', glob($this->dir . '/*') ?: []);
			rmdir($this->dir);
		}

		/**
		 * Checks that revisions are applied in numeric order, not in file name order.
		 */
		public function testRevisionsAppliedInNumericOrder() {
			file_put_contents($this->dir . '/10_add_name.sql', 'ALTER TABLE users ADD name TEXT');
			file_put_contents($this->dir . '/2_create_users.sql', 'CREATE TABLE users (id INTEGER)');

			$this->assertSame('Schema updated to revision 10', (new SchemaManager($this->db))->update('app', $this->dir));
			$this->assertSame(1, $this->db->execute('INSERT INTO users (id, name) VALUES (?, ?)', [1, 'test']));
		}

		/**
		 * Checks that every statement in a revision file runs.
		 */
		public function testRevisionRunsEveryStatement() {
			file_put_contents($this->dir . '/001_create.sql', "CREATE TABLE a (id INTEGER);\nCREATE TABLE b (id INTEGER);");

			(new SchemaManager($this->db))->update('app', $this->dir);
			$this->assertSame(1, $this->db->execute('INSERT INTO b (id) VALUES (?)', [1]));
		}

		/**
		 * Checks that a later update applies only the new revisions.
		 */
		public function testUpdateAppliesOnlyNewRevisions() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/001_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			$schema->update('app', $this->dir);
			file_put_contents($this->dir . '/002_add_name.sql', 'ALTER TABLE users ADD name TEXT');

			$this->assertSame('Schema updated to revision 2', $schema->update('app', $this->dir));
			$this->assertSame('Schema is up to date at revision 2', $schema->update('app', $this->dir));
		}

		/**
		 * Checks that a failed revision rolls back and the earlier revisions stay applied.
		 */
		public function testFailedRevisionRollsBack() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/001_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			file_put_contents($this->dir . '/002_broken.sql', "CREATE TABLE logs (id INTEGER);\nINVALID SQL;");

			$this->assertStringStartsWith('Revision 002_broken.sql failed', $schema->update('app', $this->dir));
			$this->assertSame(1, $schema->getRevision('app'));
			$this->assertNull($this->db->getValue('SELECT name FROM sqlite_master WHERE type = ? AND name = ?', ['table', 'logs']));
		}

		/**
		 * Checks that the revisions of one track do not change the revision of another track.
		 */
		public function testTracksAreIndependent() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/001_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			$schema->update('users', $this->dir);

			$this->assertSame(0, $schema->getRevision('app'));
		}

		/**
		 * Checks that a new revision file numbered below the current revision is rejected and nothing is applied.
		 */
		public function testUnappliedOlderRevisionRejected() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/002_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			$schema->update('app', $this->dir);
			file_put_contents($this->dir . '/001_create_logs.sql', 'CREATE TABLE logs (id INTEGER)');
			file_put_contents($this->dir . '/003_add_name.sql', 'ALTER TABLE users ADD name TEXT');

			$this->assertSame('Revision 1 is older than current revision 2 and is not applied', $schema->update('app', $this->dir));
			$this->assertSame(2, $schema->getRevision('app'));
		}

		/**
		 * Checks that two files with the same revision number are rejected and nothing is applied.
		 */
		public function testDuplicateRevisionRejected() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/001_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			file_put_contents($this->dir . '/1_create_logs.sql', 'CREATE TABLE logs (id INTEGER)');

			$this->assertSame('Revision 1 is used by more than one file', $schema->update('app', $this->dir));
			$this->assertSame(0, $schema->getRevision('app'));
		}

		/**
		 * Checks that a database with a higher revision than the files is reported and not changed.
		 */
		public function testSchemaAheadOfCode() {
			$schema = new SchemaManager($this->db);
			file_put_contents($this->dir . '/001_create_users.sql', 'CREATE TABLE users (id INTEGER)');
			file_put_contents($this->dir . '/002_add_name.sql', 'ALTER TABLE users ADD name TEXT');
			$schema->update('app', $this->dir);
			unlink($this->dir . '/002_add_name.sql');

			$this->assertSame('Schema is ahead of code: 2', $schema->update('app', $this->dir));
		}
	}
