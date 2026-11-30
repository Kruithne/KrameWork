<?php
	namespace KrameWork\Database\Schema;

	use KrameWork\Database\Driver\Generic;

	require_once(__DIR__ . '/../Driver/Generic.php');

	/**
	 * Applies SQL revision files to a database and records each applied revision in a meta table
	 * @package KrameWork\Database\Schema
	 */
	class SchemaManager
	{
		/**
		 * SchemaManager constructor.
		 * @api __construct
		 * @param Generic $db Database connection
		 * @param string $table Name of the meta table that records the applied revisions
		 */
		public function __construct(private Generic $db, private string $table = '_revisions') {}

		/**
		 * Applies the new revision files in a directory, in order of revision number
		 * Each file runs in its own transaction. If a file fails, that file rolls back and the earlier files stay applied.
		 * @api update
		 * @param string $track Name of the revision track, for example 'users' or 'app'
		 * @param string $directory Directory that contains the revision files
		 * @return string Status
		 */
		public function update(string $track, string $directory): string {
			try {
				$files = $this->findRevisions($directory);
			} catch (\RuntimeException $e) {
				return $e->getMessage();
			}

			$this->createTable();
			$applied = $this->getAppliedRevisions($track);
			$current = $applied ? \max($applied) : 0;
			$latest = $files ? \max(\array_keys($files)) : 0;
			if ($current > $latest)
				return 'Schema is ahead of code: ' . $current;

			foreach (\array_keys($files) as $revision) {
				if ($revision < $current && !\in_array($revision, $applied, true))
					return 'Revision ' . $revision . ' is older than current revision ' . $current . ' and is not applied';
			}

			if ($current === $latest)
				return 'Schema is up to date at revision ' . $current;

			foreach ($files as $revision => $file) {
				if ($revision <= $current)
					continue;

				$error = $this->applyRevision($track, $revision, $file);
				if ($error !== null)
					return 'Revision ' . \basename($file) . ' failed with message "' . $error . '". Current revision is ' . $this->getRevision($track);
			}

			return 'Schema updated to revision ' . $latest;
		}

		/**
		 * Returns the highest applied revision of a track
		 * @api getRevision
		 * @param string $track Name of the revision track
		 * @return int Highest applied revision, or 0 if no revision is applied
		 */
		public function getRevision(string $track): int {
			$this->createTable();
			$applied = $this->getAppliedRevisions($track);
			return $applied ? \max($applied) : 0;
		}

		/**
		 * Runs one revision file and records it in the meta table, in one transaction
		 * @param string $track Name of the revision track
		 * @param int $revision Revision number
		 * @param string $file Path of the revision file
		 * @return string|null Error message, or null if the revision is applied
		 */
		private function applyRevision(string $track, int $revision, string $file): ?string {
			$this->db->beginTransaction();
			try {
				$sql = \file_get_contents($file);
				if ($sql === false)
					throw new \RuntimeException('Unable to read ' . $file);

				$this->db->executeScript($sql);
				$this->db->execute(
					'INSERT INTO ' . $this->table . ' (track, revision, filename, applied) VALUES (?, ?, ?, ?)',
					[$track, $revision, \basename($file), \time()]
				);
				$this->db->commitTransaction();
			} catch (\Throwable $e) {
				$this->db->rollbackTransaction();
				return $e->getMessage();
			}

			return null;
		}

		/**
		 * Returns the revision files in a directory, sorted by revision number
		 * The name of each file must start with its revision number, for example 001_create_users.sql.
		 * @param string $directory Directory that contains the revision files
		 * @return array<int, string> Revision numbers as keys with file paths as values
		 * @throws \RuntimeException If the directory is missing, or a file name has no revision number or a duplicate revision number
		 */
		private function findRevisions(string $directory): array {
			$names = \is_dir($directory) ? \scandir($directory) : false;
			if ($names === false)
				throw new \RuntimeException('Revision directory not found: ' . $directory);

			$files = [];
			foreach ($names as $name) {
				if (\strtolower(\pathinfo($name, \PATHINFO_EXTENSION)) !== 'sql')
					continue;

				if (!\preg_match('/^(\d+)/', $name, $match) || (int) $match[1] < 1)
					throw new \RuntimeException('Revision file has no revision number: ' . $name);

				$revision = (int) $match[1];
				if (isset($files[$revision]))
					throw new \RuntimeException('Revision ' . $revision . ' is used by more than one file');

				$files[$revision] = $directory . \DIRECTORY_SEPARATOR . $name;
			}

			\ksort($files);
			return $files;
		}

		/**
		 * Creates the meta table if it does not exist
		 */
		private function createTable(): void {
			try {
				$this->db->getValue('SELECT COUNT(*) FROM ' . $this->table, []);
			} catch (\Throwable) {
				$this->db->execute('CREATE TABLE ' . $this->table . ' (track VARCHAR(50) NOT NULL, revision INTEGER NOT NULL, filename VARCHAR(255) NOT NULL, applied BIGINT NOT NULL, PRIMARY KEY (track, revision))', []);
			}
		}

		/**
		 * Returns the applied revisions of a track
		 * @param string $track Name of the revision track
		 * @return int[] Applied revision numbers
		 */
		private function getAppliedRevisions(string $track): array {
			$revisions = $this->db->getColumn('SELECT revision FROM ' . $this->table . ' WHERE track = ?', [$track]);
			return \array_map(fn(mixed $revision): int => \is_numeric($revision) ? (int) $revision : 0, $revisions);
		}
	}
