<?php
	namespace KrameWork\Users;

	use KrameWork\Database\Driver\Generic;

	require_once(__DIR__ . '/../Database/Driver/Generic.php');

	/**
	 * Class UserThrottle
	 * Counts attempts of an action for a subject in a fixed time window. The counters are kept in the user_throttles table.
	 * The table stores only a SHA-256 hash of the action and subject.
	 *
	 * @package KrameWork\Users
	 */
	class UserThrottle
	{
		/**
		 * UserThrottle constructor.
		 *
		 * @api __construct
		 * @param Generic $db Database that contains the user_throttles table.
		 */
		public function __construct(private Generic $db) {}

		/**
		 * Count one attempt of an action for a subject. The window starts with the first attempt and ends $window seconds later.
		 * After the window ends, the count starts again at 1.
		 *
		 * @api hit
		 * @param string $action Name of the action, for example 'login'.
		 * @param string $subject Subject of the attempt, for example an e-mail address.
		 * @param int $limit Maximum number of attempts in the window.
		 * @param int $window Length of the window in seconds.
		 * @return bool True if the attempt is in the limit. False if the subject has more than $limit attempts in the window.
		 * @throws \PDOException
		 */
		public function hit(string $action, string $subject, int $limit, int $window): bool {
			$key = self::getKey($action, $subject);
			$time = \time();

			if (!$this->increment($key, $time, $window) && !$this->insert($key, $time, $window))
				$this->increment($key, $time, $window);

			$hits = $this->db->getValue('SELECT hits FROM user_throttles WHERE throttle_key = ?', [$key]);
			return \is_numeric($hits) && (int) $hits <= $limit;
		}

		/**
		 * Remove one counted attempt of an action for a subject. The count does not go below zero.
		 *
		 * @api forgive
		 * @param string $action Name of the action.
		 * @param string $subject Subject of the attempt.
		 */
		public function forgive(string $action, string $subject): void {
			$this->db->execute('UPDATE user_throttles SET hits = hits - 1 WHERE throttle_key = ? AND hits > 0', [self::getKey($action, $subject)]);
		}

		/**
		 * Remove all counted attempts of an action for a subject.
		 *
		 * @api clear
		 * @param string $action Name of the action.
		 * @param string $subject Subject of the attempt.
		 */
		public function clear(string $action, string $subject): void {
			$this->db->execute('DELETE FROM user_throttles WHERE throttle_key = ?', [self::getKey($action, $subject)]);
		}

		/**
		 * Add one attempt to a counter. An expired counter starts a new window with one attempt.
		 *
		 * @param string $key Key of the counter.
		 * @param int $time Current Unix time.
		 * @param int $window Length of the window in seconds.
		 * @return bool False if no counter has the key.
		 */
		private function increment(string $key, int $time, int $window): bool {
			return $this->db->execute(
				'UPDATE user_throttles SET hits = CASE WHEN expires <= ? THEN 1 ELSE hits + 1 END, expires = CASE WHEN expires <= ? THEN ? ELSE expires END WHERE throttle_key = ?',
				[$time, $time, $time + $window, $key]
			) > 0;
		}

		/**
		 * Delete the expired counters and insert a counter with one attempt.
		 *
		 * @param string $key Key of the counter.
		 * @param int $time Current Unix time.
		 * @param int $window Length of the window in seconds.
		 * @return bool False if a counter with the key was inserted by a parallel request.
		 * @throws \PDOException
		 */
		private function insert(string $key, int $time, int $window): bool {
			$this->db->execute('DELETE FROM user_throttles WHERE expires <= ?', [$time]);

			try {
				$this->db->execute('INSERT INTO user_throttles (throttle_key, hits, expires) VALUES (?, ?, ?)', [$key, 1, $time + $window]);
			} catch (\PDOException $e) {
				if (\str_starts_with((string) $e->getCode(), '23'))
					return false;

				throw $e;
			}

			return true;
		}

		/**
		 * Get the SHA-256 hash of an action and a subject.
		 *
		 * @param string $action Name of the action.
		 * @param string $subject Subject of the attempt.
		 * @return string
		 */
		private static function getKey(string $action, string $subject): string {
			return \hash('sha256', $action . "\n" . $subject);
		}
	}
