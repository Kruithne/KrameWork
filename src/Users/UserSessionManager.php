<?php
	namespace KrameWork\Users;

	use KrameWork\Database\Driver\Generic;
	use KrameWork\HTTP\HTTPContext;

	require_once(__DIR__ . '/../Database/Driver/Generic.php');
	require_once(__DIR__ . '/../HTTP/HTTPContext.php');
	require_once(__DIR__ . '/UserAccountFlags.php');
	require_once(__DIR__ . '/UserSession.php');
	require_once(__DIR__ . '/UnknownUserException.php');

	/**
	 * Class UserSessionManager
	 * Creates, finds and ends user sessions. A cookie identifies the session of the current request.
	 *
	 * @package KrameWork\Users
	 */
	class UserSessionManager
	{
		const DEFAULT_COOKIE_NAME = 'session_id';
		const DEFAULT_LIFETIME = 2592000;
		const DEFAULT_IDLE_TIMEOUT = 604800;
		const ACTIVITY_INTERVAL = 60;
		const DEFAULT_SESSION_TABLE = 'user_sessions';
		const DEFAULT_ACCOUNT_TABLE = 'user_accounts';

		/**
		 * UserSessionManager constructor.
		 *
		 * @api __construct
		 * @param Generic $db Database that contains the user tables.
		 * @param string $cookieName Name of the session cookie.
		 * @param int $lifetime Absolute lifetime of a session in seconds, counted from its creation.
		 * @param int $idleTimeout Time in seconds without activity after which a session expires.
		 * @param bool|null $secureCookie Set the Secure flag on the session cookie. Null uses HTTPContext::isSecure().
		 * @param string $sessionTable Name of the table that contains the sessions.
		 * @param string $accountTable Name of the table that contains the user accounts. It must have the columns id and flags.
		 * @param int $blockedFlags Account flags that stop a session. A session of an account with one of these flags is not returned.
		 */
		public function __construct(private Generic $db, private string $cookieName = self::DEFAULT_COOKIE_NAME, private int $lifetime = self::DEFAULT_LIFETIME, private int $idleTimeout = self::DEFAULT_IDLE_TIMEOUT, private ?bool $secureCookie = null, private string $sessionTable = self::DEFAULT_SESSION_TABLE, private string $accountTable = self::DEFAULT_ACCOUNT_TABLE, private int $blockedFlags = UserAccountFlags::ACCOUNT_DISABLED) {}

		/**
		 * Create a session for a user account. This does not set a cookie.
		 * This deletes all expired sessions.
		 *
		 * @api create
		 * @param int $userID ID of the user account.
		 * @return UserSession
		 * @throws UnknownUserException
		 */
		public function create(int $userID): UserSession {
			$flags = $this->db->getValue('SELECT flags FROM ' . $this->accountTable . ' WHERE id = ?', [$userID]);
			if (!\is_numeric($flags))
				throw new UnknownUserException('No user account with ID ' . $userID);

			$this->purgeExpired();

			$sessionID = \bin2hex(\random_bytes(32));
			$time = \time();

			$this->db->execute('INSERT INTO ' . $this->sessionTable . ' (session_id, user_id, created, updated, last_active) VALUES (?, ?, ?, ?, ?)', [self::hashSessionID($sessionID), $userID, $time, $time, $time]);
			return new UserSession($sessionID, $userID, (int) $flags, $time);
		}

		/**
		 * Create a session for a user account and set the session cookie.
		 * This ends the session of the current request, if one exists.
		 *
		 * @api start
		 * @param int $userID ID of the user account.
		 * @return UserSession
		 * @throws UnknownUserException
		 */
		public function start(int $userID): UserSession {
			$previousID = HTTPContext::getCookie($this->cookieName);
			$session = $this->create($userID);

			if ($previousID !== null)
				$this->end($previousID);

			HTTPContext::setCookie($this->cookieName, $session->sessionID, \time() + $this->lifetime, secure: $this->secureCookie);

			return $session;
		}

		/**
		 * Get a session by ID and record the activity of the session.
		 * An expired session is deleted and not returned. A session of an account with a blocked flag is not returned.
		 *
		 * @api get
		 * @param string $sessionID ID of the session.
		 * @return UserSession|null Null if the session does not exist, has expired or the account has a blocked flag.
		 */
		public function get(string $sessionID): ?UserSession {
			$hash = self::hashSessionID($sessionID);
			$row = $this->db->getRow(
				'SELECT s.user_id, s.created, s.updated, s.last_active, a.flags FROM ' . $this->sessionTable . ' s INNER JOIN ' . $this->accountTable . ' a ON a.id = s.user_id WHERE s.session_id = ?',
				[$hash]
			);

			if ($row === null || !\is_numeric($row->user_id) || !\is_numeric($row->created) || !\is_numeric($row->updated) || !\is_numeric($row->last_active) || !\is_numeric($row->flags))
				return null;

			$time = \time();
			if ((int) $row->created <= $time - $this->lifetime || (int) $row->last_active <= $time - $this->idleTimeout) {
				$this->db->execute('DELETE FROM ' . $this->sessionTable . ' WHERE session_id = ?', [$hash]);
				return null;
			}

			if (((int) $row->flags & $this->blockedFlags) !== 0)
				return null;

			if ($time - (int) $row->last_active >= self::ACTIVITY_INTERVAL)
				$this->db->execute('UPDATE ' . $this->sessionTable . ' SET last_active = ? WHERE session_id = ?', [$time, $hash]);

			return new UserSession($sessionID, (int) $row->user_id, (int) $row->flags, (int) $row->updated);
		}

		/**
		 * Get the session of the current request from the session cookie.
		 *
		 * @api getCurrent
		 * @return UserSession|null Null if the request has no valid session.
		 */
		public function getCurrent(): ?UserSession {
			$sessionID = HTTPContext::getCookie($this->cookieName);
			if ($sessionID === null)
				return null;

			return $this->get($sessionID);
		}

		/**
		 * End a session. This does not remove a cookie.
		 *
		 * @api end
		 * @param string $sessionID ID of the session.
		 */
		public function end(string $sessionID): void {
			$this->db->execute('DELETE FROM ' . $this->sessionTable . ' WHERE session_id = ?', [self::hashSessionID($sessionID)]);
		}

		/**
		 * End the session of the current request and remove the session cookie.
		 *
		 * @api endCurrent
		 */
		public function endCurrent(): void {
			$sessionID = HTTPContext::getCookie($this->cookieName);
			if ($sessionID === null)
				return;

			$this->end($sessionID);
			HTTPContext::deleteCookie($this->cookieName, secure: $this->secureCookie);
		}

		/**
		 * End all sessions of a user account.
		 *
		 * @api endAll
		 * @param int $userID ID of the user account.
		 */
		public function endAll(int $userID): void {
			$this->db->execute('DELETE FROM ' . $this->sessionTable . ' WHERE user_id = ?', [$userID]);
		}

		/**
		 * Set the updated time of all sessions of the given user accounts to now.
		 * Use this to tell clients that the account data changed.
		 *
		 * @api refresh
		 * @param int ...$userIDs IDs of the user accounts.
		 */
		public function refresh(int ...$userIDs): void {
			if (\count($userIDs) === 0)
				return;

			$placeholders = \implode(', ', \array_fill(0, \count($userIDs), '?'));
			$this->db->execute('UPDATE ' . $this->sessionTable . ' SET updated = ? WHERE user_id IN (' . $placeholders . ')', [\time(), ...$userIDs]);
		}

		/**
		 * Delete all sessions that are older than the lifetime or that were not active for the idle timeout.
		 *
		 * @api purgeExpired
		 * @return int Number of deleted sessions.
		 */
		public function purgeExpired(): int {
			$time = \time();
			return $this->db->execute('DELETE FROM ' . $this->sessionTable . ' WHERE created <= ? OR last_active <= ?', [$time - $this->lifetime, $time - $this->idleTimeout]);
		}

		/**
		 * Get the SHA-256 hash of a session ID. The database stores only the hash.
		 *
		 * @param string $sessionID ID of the session.
		 * @return string
		 */
		private static function hashSessionID(string $sessionID): string {
			return \hash('sha256', $sessionID);
		}
	}
