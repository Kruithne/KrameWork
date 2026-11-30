<?php
	namespace KrameWork\Users;

	use KrameWork\Database\Driver\Generic;
	use KrameWork\Security\Password;

	require_once(__DIR__ . '/../Database/Driver/Generic.php');
	require_once(__DIR__ . '/../Security/Password.php');
	require_once(__DIR__ . '/IUserMailer.php');
	require_once(__DIR__ . '/UserAccountFlags.php');
	require_once(__DIR__ . '/LoginResult.php');
	require_once(__DIR__ . '/RegisterResult.php');
	require_once(__DIR__ . '/VerificationResult.php');
	require_once(__DIR__ . '/SendCodeStatus.php');
	require_once(__DIR__ . '/PasswordResetStatus.php');
	require_once(__DIR__ . '/PasswordResetResult.php');
	require_once(__DIR__ . '/PasswordChangeStatus.php');
	require_once(__DIR__ . '/UnknownUserException.php');
	require_once(__DIR__ . '/UserThrottle.php');

	/**
	 * Class UserManager
	 * Registers and deletes user accounts, checks logins, verifies accounts, changes and resets passwords and checks permissions.
	 *
	 * @package KrameWork\Users
	 */
	class UserManager
	{
		const VERIFY_MAX_ATTEMPTS = 5;
		const VERIFY_SEND_INTERVAL = 300;
		const VERIFY_LIFETIME = 3600;
		const RESET_SEND_INTERVAL = 300;
		const RESET_LIFETIME = 3600;
		const RESET_ADDRESS_MAX_ATTEMPTS = 5;
		const RESET_ATTEMPT_WINDOW = 3600;
		const LOGIN_MAX_ATTEMPTS = 5;
		const LOGIN_ADDRESS_MAX_ATTEMPTS = 20;
		const LOGIN_ATTEMPT_WINDOW = 900;
		const REGISTER_MAX_ATTEMPTS = 5;
		const REGISTER_ATTEMPT_WINDOW = 3600;
		const PASSWORD_MIN_LENGTH = 8;
		const PASSWORD_MAX_LENGTH = 1024;
		const USER_TABLES = ['user_sessions', 'user_permissions', 'user_verification_codes', 'user_reset_tokens', 'oauth_accounts', 'oauth_states'];
		private const THROTTLE_LOGIN = 'login';
		private const THROTTLE_LOGIN_ADDRESS = 'login_address';
		private const THROTTLE_PASSWORD_CHANGE = 'password_change';
		private const THROTTLE_REGISTER = 'register';
		private const THROTTLE_RESET_ADDRESS = 'reset_address';
		private const BCRYPT_MAX_LENGTH = 72;
		private const EMAIL_MAX_LENGTH = 254;

		/**
		 * UserManager constructor.
		 *
		 * @api __construct
		 * @param Generic $db Database that contains the user tables.
		 * @param IUserMailer $mailer Sends verification codes, password reset tokens and password change notifications.
		 */
		public function __construct(private Generic $db, private IUserMailer $mailer) {
			$this->throttle = new UserThrottle($db);
		}

		/**
		 * Register a user account that requires verification, and send the verification code.
		 * The e-mail address is trimmed and changed to lower case. Each attempt is counted for the client address.
		 * More than REGISTER_MAX_ATTEMPTS attempts in REGISTER_ATTEMPT_WINDOW seconds give THROTTLED.
		 * The checks run in this order: throttle, e-mail address, password, insert.
		 *
		 * @api register
		 * @param string $email E-mail address of the account.
		 * @param Password $password Password of the account.
		 * @param string $clientAddress Address of the client. An empty string skips the limit.
		 * @return RegisterResult
		 * @throws \Throwable
		 */
		public function register(string $email, Password $password, string $clientAddress): RegisterResult {
			if ($clientAddress !== '' && !$this->throttle->hit(self::THROTTLE_REGISTER, $clientAddress, self::REGISTER_MAX_ATTEMPTS, self::REGISTER_ATTEMPT_WINDOW))
				return new RegisterResult(RegisterStatus::THROTTLED);

			$email = self::normalizeEmail($email);
			if (!self::isValidEmail($email))
				return new RegisterResult(RegisterStatus::INVALID_EMAIL);

			if (!$this->isValidPassword($password))
				return new RegisterResult(RegisterStatus::INVALID_PASSWORD);

			try {
				$this->db->execute(
					'INSERT INTO user_accounts (email, password, flags, registered) VALUES (?, ?, ?, ?)',
					[$email, $password->asHash(self::getHashAlgorithm()), UserAccountFlags::REQUIRES_VERIFICATION, \time()]
				);
			} catch (\PDOException $e) {
				if (\str_starts_with((string) $e->getCode(), '23'))
					return new RegisterResult(RegisterStatus::EMAIL_IN_USE);

				throw $e;
			}

			$userID = (int) $this->db->getLastInsertID();
			$this->createVerification($userID);
			return new RegisterResult(RegisterStatus::SUCCESS, $userID);
		}

		/**
		 * Check a password against the password policy. The password must have at least PASSWORD_MIN_LENGTH characters.
		 * It must have at most PASSWORD_MAX_LENGTH bytes. If PHP has no Argon2id support, the maximum is 72 bytes and
		 * the password must not contain a NUL byte.
		 *
		 * @api isValidPassword
		 * @param Password $password Password to check.
		 * @return bool False if the password is outside the policy or is not valid UTF-8.
		 */
		public function isValidPassword(Password $password): bool {
			$length = \preg_match_all('/./su', (string) $password);
			return $length !== false && $length >= self::PASSWORD_MIN_LENGTH && self::isHashable($password);
		}

		/**
		 * Get a verification token for a user account. If the account has an open verification, this gives a new token for it and sends no code.
		 * Otherwise, this creates a new verification and sends the code. A verification expires VERIFY_LIFETIME seconds after it is created.
		 *
		 * @api createVerification
		 * @param int $userID ID of the user account.
		 * @return string Verification token.
		 * @throws \Throwable
		 */
		public function createVerification(int $userID): string {
			$email = $this->db->getValue('SELECT email FROM user_accounts WHERE id = ?', [$userID]);
			if (!\is_string($email))
				throw new UnknownUserException('No user account with ID ' . $userID);

			$time = \time();
			$this->db->execute('DELETE FROM user_verification_codes WHERE user_id = ? AND created <= ?', [$userID, $time - self::VERIFY_LIFETIME]);

			$token = $this->getVerificationToken($userID);
			if ($token !== null)
				return $token;

			$token = self::generateToken();
			$code = self::generateCode();

			try {
				$this->db->execute(
					'INSERT INTO user_verification_codes (token, user_id, code, attempts, last_sent, created) VALUES (?, ?, ?, ?, ?, ?)',
					[self::hashSecret($token), $userID, self::hashSecret($code), 0, $time, $time]
				);
			} catch (\PDOException $e) {
				$token = \str_starts_with((string) $e->getCode(), '23') ? $this->getVerificationToken($userID) : null;
				if ($token === null)
					throw $e;

				return $token;
			}

			$this->mailer->sendVerificationCode($userID, $email, $token, $code);
			return $token;
		}

		/**
		 * Check if a user account uses an e-mail address.
		 *
		 * @api emailInUse
		 * @param string $email E-mail address to check.
		 * @return bool
		 */
		public function emailInUse(string $email): bool {
			return $this->db->getValue('SELECT 1 FROM user_accounts WHERE email = ?', [self::normalizeEmail($email)]) !== null;
		}

		/**
		 * Check the e-mail address and password of a login attempt. This does not start a session.
		 * Each attempt that is not throttled does one password hash operation, so the response time does not show if an account exists.
		 * Each attempt is counted for the e-mail address and the client address. If one of them has too many attempts in
		 * LOGIN_ATTEMPT_WINDOW seconds, the result is THROTTLED and the password is not checked. A correct password clears
		 * the count of the e-mail address and removes the attempt from the count of the client address.
		 * A password that cannot be hashed with the current algorithm gives INVALID_PASSWORD with no hash operation and no account lookup.
		 * The minimum password length does not apply. If a correct password has a hash of an old algorithm or cost, a new hash is stored.
		 *
		 * @api verifyLogin
		 * @param string $email E-mail address of the account.
		 * @param Password $password Password given for the account.
		 * @param string $clientAddress Address of the client. An empty string skips the limit for the client address.
		 * @return LoginResult
		 * @throws \PDOException
		 */
		public function verifyLogin(string $email, Password $password, string $clientAddress): LoginResult {
			$email = self::normalizeEmail($email);
			$emailAllowed = $this->throttle->hit(self::THROTTLE_LOGIN, $email, self::LOGIN_MAX_ATTEMPTS, self::LOGIN_ATTEMPT_WINDOW);
			$addressAllowed = $clientAddress === '' || $this->throttle->hit(self::THROTTLE_LOGIN_ADDRESS, $clientAddress, self::LOGIN_ADDRESS_MAX_ATTEMPTS, self::LOGIN_ATTEMPT_WINDOW);

			if (!$emailAllowed || !$addressAllowed)
				return new LoginResult(LoginStatus::THROTTLED);

			if (!self::isHashable($password))
				return new LoginResult(LoginStatus::INVALID_PASSWORD);

			$result = $this->checkPassword($email, $password);
			if ($result->status === LoginStatus::NO_ACCOUNT || $result->status === LoginStatus::INVALID_PASSWORD)
				return $result;

			$this->throttle->clear(self::THROTTLE_LOGIN, $email);
			if ($clientAddress !== '')
				$this->throttle->forgive(self::THROTTLE_LOGIN_ADDRESS, $clientAddress);

			return $result;
		}

		/**
		 * Get a new verification token for the open verification of a user account.
		 * The old token stops working. The code and the attempt count do not change.
		 *
		 * @api getVerificationToken
		 * @param int $userID ID of the user account.
		 * @return string|null Null if the account has no open verification, or if the verification has expired.
		 */
		public function getVerificationToken(int $userID): ?string {
			$token = self::generateToken();
			if ($this->db->execute('UPDATE user_verification_codes SET token = ? WHERE user_id = ? AND created > ?', [self::hashSecret($token), $userID, \time() - self::VERIFY_LIFETIME]) === 0)
				return null;

			return $token;
		}

		/**
		 * Check a verification code. A correct code removes the REQUIRES_VERIFICATION flag. A code can be used one time.
		 * After VERIFY_MAX_ATTEMPTS incorrect codes, the verification is locked until it expires.
		 *
		 * @api checkVerificationCode
		 * @param string $token Verification token.
		 * @param string $code Verification code given by the user.
		 * @return VerificationResult
		 * @throws \Throwable
		 */
		public function checkVerificationCode(string $token, string $code): VerificationResult {
			$tokenHash = self::hashSecret($token);
			$cutoff = \time() - self::VERIFY_LIFETIME;
			$counted = $this->db->execute(
				'UPDATE user_verification_codes SET attempts = attempts + 1 WHERE token = ? AND attempts < ? AND created > ?',
				[$tokenHash, self::VERIFY_MAX_ATTEMPTS, $cutoff]
			);

			$row = $this->db->getRow('SELECT user_id, code, attempts, created FROM user_verification_codes WHERE token = ?', [$tokenHash]);
			if ($row === null)
				return new VerificationResult(VerificationStatus::INVALID_CODE);

			if (self::toInt($row->created) <= $cutoff)
				return new VerificationResult(VerificationStatus::CODE_EXPIRED);

			if ($counted === 0)
				return new VerificationResult(VerificationStatus::TOO_MANY_ATTEMPTS);

			if (!\hash_equals(self::toString($row->code), self::hashSecret($code))) {
				if (self::toInt($row->attempts) < self::VERIFY_MAX_ATTEMPTS)
					return new VerificationResult(VerificationStatus::INVALID_CODE);

				return new VerificationResult(VerificationStatus::TOO_MANY_ATTEMPTS);
			}

			$userID = self::toInt($row->user_id);
			$this->db->beginTransaction();
			try {
				if ($this->db->execute('DELETE FROM user_verification_codes WHERE token = ?', [$tokenHash]) === 0) {
					$this->db->rollbackTransaction();
					return new VerificationResult(VerificationStatus::INVALID_CODE);
				}

				$this->db->execute('UPDATE user_accounts SET flags = flags & ? WHERE id = ?', [~UserAccountFlags::REQUIRES_VERIFICATION, $userID]);
				$this->db->commitTransaction();
			} catch (\Throwable $e) {
				$this->db->rollbackTransaction();
				throw $e;
			}

			return new VerificationResult(VerificationStatus::SUCCESS, $userID);
		}

		/**
		 * Send a new verification code for a verification token. The old code stops working.
		 * The code is sent at most one time in VERIFY_SEND_INTERVAL seconds, unless forced.
		 * A verification that has expired or is locked gets no code.
		 *
		 * @api sendVerificationCode
		 * @param string $token Verification token.
		 * @param bool $force Send the code even if it was sent recently.
		 * @return SendCodeStatus
		 */
		public function sendVerificationCode(string $token, bool $force = false): SendCodeStatus {
			$tokenHash = self::hashSecret($token);
			$row = $this->db->getRow(
				'SELECT v.user_id, a.email FROM user_verification_codes v INNER JOIN user_accounts a ON a.id = v.user_id WHERE v.token = ? AND v.attempts < ? AND v.created > ?',
				[$tokenHash, self::VERIFY_MAX_ATTEMPTS, \time() - self::VERIFY_LIFETIME]
			);

			if ($row === null)
				return SendCodeStatus::INVALID_TOKEN;

			$code = self::generateCode();
			$codeHash = self::hashSecret($code);
			$time = \time();

			if ($force)
				$this->db->execute('UPDATE user_verification_codes SET code = ?, last_sent = ? WHERE token = ?', [$codeHash, $time, $tokenHash]);
			else if ($this->db->execute('UPDATE user_verification_codes SET code = ?, last_sent = ? WHERE token = ? AND last_sent <= ?', [$codeHash, $time, $tokenHash, $time - self::VERIFY_SEND_INTERVAL]) === 0)
				return SendCodeStatus::THROTTLED;

			$this->mailer->sendVerificationCode(self::toInt($row->user_id), self::toString($row->email), $token, $code);
			return SendCodeStatus::SUCCESS;
		}

		/**
		 * Send a password reset token to the user account with an e-mail address.
		 * A token is sent at most one time in RESET_SEND_INTERVAL seconds for each account.
		 * Each request is counted for the client address. More than RESET_ADDRESS_MAX_ATTEMPTS requests in
		 * RESET_ATTEMPT_WINDOW seconds give THROTTLED.
		 *
		 * @api requestPasswordReset
		 * @param string $email E-mail address of the account.
		 * @param string $clientAddress Address of the client. An empty string skips the limit.
		 * @return PasswordResetStatus
		 * @throws \PDOException
		 */
		public function requestPasswordReset(string $email, string $clientAddress): PasswordResetStatus {
			if ($clientAddress !== '' && !$this->throttle->hit(self::THROTTLE_RESET_ADDRESS, $clientAddress, self::RESET_ADDRESS_MAX_ATTEMPTS, self::RESET_ATTEMPT_WINDOW))
				return PasswordResetStatus::THROTTLED;

			$row = $this->db->getRow('SELECT id, email, flags FROM user_accounts WHERE email = ?', [self::normalizeEmail($email)]);
			return $this->issuePasswordReset($row);
		}

		/**
		 * Send a password reset token to the user account with an ID.
		 * A token is sent at most one time in RESET_SEND_INTERVAL seconds for each account.
		 *
		 * @api requestPasswordResetByID
		 * @param int $userID ID of the user account.
		 * @return PasswordResetStatus
		 * @throws \PDOException
		 */
		public function requestPasswordResetByID(int $userID): PasswordResetStatus {
			$row = $this->db->getRow('SELECT id, email, flags FROM user_accounts WHERE id = ?', [$userID]);
			return $this->issuePasswordReset($row);
		}

		/**
		 * Set a new password with a password reset token. This removes the FORCE_PASSWORD_RESET and REQUIRES_VERIFICATION flags,
		 * deletes all sessions of the account, clears the login attempt count of the e-mail address and sends a notification. A token is valid for RESET_LIFETIME seconds and can be used one time.
		 * A password outside the password policy gives INVALID_PASSWORD and does not use the token.
		 *
		 * @api applyPasswordReset
		 * @param string $token Password reset token.
		 * @param Password $password New password.
		 * @return PasswordResetResult
		 * @throws \Throwable
		 */
		public function applyPasswordReset(string $token, Password $password): PasswordResetResult {
			if (!$this->isValidPassword($password))
				return new PasswordResetResult(PasswordResetStatus::INVALID_PASSWORD);

			$tokenHash = self::hashSecret($token);
			$row = $this->db->getRow(
				'SELECT t.user_id, t.reset_sent, a.email FROM user_reset_tokens t INNER JOIN user_accounts a ON a.id = t.user_id WHERE t.reset_token = ?',
				[$tokenHash]
			);
			if ($row === null)
				return new PasswordResetResult(PasswordResetStatus::INVALID_TOKEN);

			$cutoff = \time() - self::RESET_LIFETIME;
			if (self::toInt($row->reset_sent) < $cutoff)
				return new PasswordResetResult(PasswordResetStatus::TOKEN_EXPIRED);

			$userID = self::toInt($row->user_id);
			$hash = $password->asHash(self::getHashAlgorithm());

			$this->db->beginTransaction();
			try {
				$deleted = $this->db->execute('DELETE FROM user_reset_tokens WHERE reset_token = ? AND reset_sent >= ?', [$tokenHash, $cutoff]);
				if ($deleted === 0) {
					$this->db->rollbackTransaction();
					return new PasswordResetResult(PasswordResetStatus::INVALID_TOKEN);
				}

				$this->db->execute(
					'UPDATE user_accounts SET password = ?, flags = flags & ? WHERE id = ?',
					[$hash, ~(UserAccountFlags::FORCE_PASSWORD_RESET | UserAccountFlags::REQUIRES_VERIFICATION), $userID]
				);
				$this->db->execute('DELETE FROM user_verification_codes WHERE user_id = ?', [$userID]);
				$this->db->execute('DELETE FROM user_sessions WHERE user_id = ?', [$userID]);
				$this->db->commitTransaction();
			} catch (\Throwable $e) {
				$this->db->rollbackTransaction();
				throw $e;
			}

			$email = self::toString($row->email);
			$this->throttle->clear(self::THROTTLE_LOGIN, self::normalizeEmail($email));
			$this->mailer->sendPasswordChanged($userID, $email);
			return new PasswordResetResult(PasswordResetStatus::SUCCESS, $userID);
		}

		/**
		 * Change the password of a user account with the current password. Each check of the current password is counted for the user ID.
		 * More than LOGIN_MAX_ATTEMPTS checks in LOGIN_ATTEMPT_WINDOW seconds give THROTTLED. A correct current password clears the count.
		 * A success removes the FORCE_PASSWORD_RESET flag, deletes the password reset token and all sessions of the account,
		 * and sends a notification. Start a new session for the current client after a success.
		 *
		 * @api changePassword
		 * @param int $userID ID of the user account.
		 * @param Password $current Current password of the account.
		 * @param Password $new New password.
		 * @return PasswordChangeStatus
		 * @throws \Throwable
		 */
		public function changePassword(int $userID, Password $current, Password $new): PasswordChangeStatus {
			$row = $this->db->getRow('SELECT email, password, flags FROM user_accounts WHERE id = ?', [$userID]);
			if ($row === null)
				return PasswordChangeStatus::NO_ACCOUNT;

			if ((self::toInt($row->flags) & UserAccountFlags::OAUTH_ACCOUNT) !== 0)
				return PasswordChangeStatus::OAUTH_ACCOUNT;

			if (!$this->isValidPassword($new))
				return PasswordChangeStatus::INVALID_NEW_PASSWORD;

			if (!$this->throttle->hit(self::THROTTLE_PASSWORD_CHANGE, (string) $userID, self::LOGIN_MAX_ATTEMPTS, self::LOGIN_ATTEMPT_WINDOW))
				return PasswordChangeStatus::THROTTLED;

			if (!self::isHashable($current) || !$current->verify(self::toString($row->password)))
				return PasswordChangeStatus::INVALID_PASSWORD;

			$hash = $new->asHash(self::getHashAlgorithm());

			$this->db->beginTransaction();
			try {
				$this->db->execute('UPDATE user_accounts SET password = ?, flags = flags & ? WHERE id = ?', [$hash, ~UserAccountFlags::FORCE_PASSWORD_RESET, $userID]);
				$this->db->execute('DELETE FROM user_reset_tokens WHERE user_id = ?', [$userID]);
				$this->db->execute('DELETE FROM user_sessions WHERE user_id = ?', [$userID]);
				$this->db->commitTransaction();
			} catch (\Throwable $e) {
				$this->db->rollbackTransaction();
				throw $e;
			}

			$this->throttle->clear(self::THROTTLE_PASSWORD_CHANGE, (string) $userID);
			$this->mailer->sendPasswordChanged($userID, self::toString($row->email));
			return PasswordChangeStatus::SUCCESS;
		}

		/**
		 * Set or clear a flag on a user account.
		 *
		 * @api setFlag
		 * @param int $userID ID of the user account.
		 * @param int $flag One of the UserAccountFlags constants.
		 * @param bool $state True to set the flag, false to clear it.
		 */
		public function setFlag(int $userID, int $flag, bool $state): void {
			if ($state)
				$this->db->execute('UPDATE user_accounts SET flags = flags | ? WHERE id = ?', [$flag, $userID]);
			else
				$this->db->execute('UPDATE user_accounts SET flags = flags & ? WHERE id = ?', [~$flag, $userID]);
		}

		/**
		 * Check if a user account has a permission. The ALL_PERMISSIONS flag gives all permissions.
		 * A disabled account has no permissions.
		 *
		 * @api hasPermission
		 * @param int $userID ID of the user account.
		 * @param int $permission Permission defined by the application.
		 * @return bool
		 */
		public function hasPermission(int $userID, int $permission): bool {
			$flags = $this->db->getValue('SELECT flags FROM user_accounts WHERE id = ?', [$userID]);
			if (!\is_numeric($flags) || ((int) $flags & UserAccountFlags::ACCOUNT_DISABLED) !== 0)
				return false;

			if (((int) $flags & UserAccountFlags::ALL_PERMISSIONS) !== 0)
				return true;

			return $this->db->getValue('SELECT 1 FROM user_permissions WHERE user_id = ? AND permission = ?', [$userID, $permission]) !== null;
		}

		/**
		 * Give a permission to a user account, or take it away.
		 *
		 * @api setPermission
		 * @param int $userID ID of the user account.
		 * @param int $permission Permission defined by the application.
		 * @param bool $state True to give the permission, false to take it away.
		 * @throws \PDOException
		 */
		public function setPermission(int $userID, int $permission, bool $state): void {
			if (!$state) {
				$this->db->execute('DELETE FROM user_permissions WHERE user_id = ? AND permission = ?', [$userID, $permission]);
				return;
			}

			try {
				$this->db->execute('INSERT INTO user_permissions (user_id, permission) VALUES (?, ?)', [$userID, $permission]);
			} catch (\PDOException $e) {
				if (!\str_starts_with((string) $e->getCode(), '23'))
					throw $e;
			}
		}

		/**
		 * Delete a user account with its sessions, permissions, OAuth identities, OAuth link states, verification and password reset.
		 * Delete the application data of the account first.
		 *
		 * @api deleteAccount
		 * @param int $userID ID of the user account.
		 * @return bool False if no account has the ID.
		 * @throws \Throwable
		 */
		public function deleteAccount(int $userID): bool {
			$this->db->beginTransaction();
			try {
				foreach (self::USER_TABLES as $table)
					$this->db->execute('DELETE FROM ' . $table . ' WHERE user_id = ?', [$userID]);

				$deleted = $this->db->execute('DELETE FROM user_accounts WHERE id = ?', [$userID]);
				$this->db->commitTransaction();
			} catch (\Throwable $e) {
				$this->db->rollbackTransaction();
				throw $e;
			}

			return $deleted > 0;
		}

		/**
		 * Check the password of the account with an e-mail address. A correct password with a hash of an old algorithm or cost gets a new hash.
		 *
		 * @param string $email Normalized e-mail address of the account.
		 * @param Password $password Password given for the account.
		 * @return LoginResult
		 */
		private function checkPassword(string $email, Password $password): LoginResult {
			$row = $this->db->getRow('SELECT id, password, flags FROM user_accounts WHERE email = ?', [$email]);
			$flags = $row !== null ? self::toInt($row->flags) : 0;

			if ($row === null || ($flags & UserAccountFlags::OAUTH_ACCOUNT) !== 0) {
				self::spendHashTime($password);
				return new LoginResult($row === null ? LoginStatus::NO_ACCOUNT : LoginStatus::INVALID_PASSWORD);
			}

			$hash = self::toString($row->password);
			if (!$password->verify($hash))
				return new LoginResult(LoginStatus::INVALID_PASSWORD);

			$userID = self::toInt($row->id);
			if (Password::needsRehash($hash, self::getHashAlgorithm()))
				$this->db->execute('UPDATE user_accounts SET password = ? WHERE id = ? AND password = ?', [$password->asHash(self::getHashAlgorithm()), $userID, $hash]);

			if (($flags & UserAccountFlags::ACCOUNT_DISABLED) !== 0)
				return new LoginResult(LoginStatus::ACCOUNT_DISABLED);

			if (($flags & UserAccountFlags::FORCE_PASSWORD_RESET) !== 0)
				return new LoginResult(LoginStatus::REQUIRES_PASSWORD_RESET, $userID);

			if (($flags & UserAccountFlags::REQUIRES_VERIFICATION) !== 0)
				return new LoginResult(LoginStatus::REQUIRES_VERIFICATION, $userID);

			return new LoginResult(LoginStatus::SUCCESS, $userID);
		}

		/**
		 * Issue a password reset token for a user account row and send it.
		 *
		 * @param \stdClass|null $row Account row with id, email and flags, or null.
		 * @return PasswordResetStatus
		 * @throws \PDOException
		 */
		private function issuePasswordReset(?\stdClass $row): PasswordResetStatus {
			if ($row === null)
				return PasswordResetStatus::NO_ACCOUNT;

			if ((self::toInt($row->flags) & UserAccountFlags::OAUTH_ACCOUNT) !== 0)
				return PasswordResetStatus::OAUTH_ACCOUNT;

			$userID = self::toInt($row->id);
			$token = self::generateToken();
			$tokenHash = self::hashSecret($token);
			$time = \time();

			$updated = $this->db->execute(
				'UPDATE user_reset_tokens SET reset_token = ?, reset_sent = ? WHERE user_id = ? AND reset_sent <= ?',
				[$tokenHash, $time, $userID, $time - self::RESET_SEND_INTERVAL]
			);

			if ($updated === 0) {
				try {
					$this->db->execute('INSERT INTO user_reset_tokens (user_id, reset_token, reset_sent) VALUES (?, ?, ?)', [$userID, $tokenHash, $time]);
				} catch (\PDOException $e) {
					if (\str_starts_with((string) $e->getCode(), '23'))
						return PasswordResetStatus::THROTTLED;

					throw $e;
				}
			}

			$this->mailer->sendPasswordReset($userID, self::toString($row->email), $token);
			return PasswordResetStatus::SUCCESS;
		}

		/**
		 * Hash a password and discard the hash. This takes the same time as a password check against a stored hash.
		 *
		 * @param Password $password Password given for the account.
		 */
		private static function spendHashTime(Password $password): void {
			$password->asHash(self::getHashAlgorithm());
		}

		/**
		 * Get the algorithm for new password hashes. This is Argon2id, or bcrypt if PHP has no Argon2id support.
		 *
		 * @return string
		 */
		private static function getHashAlgorithm(): string {
			return \defined('PASSWORD_ARGON2ID') ? \PASSWORD_ARGON2ID : \PASSWORD_BCRYPT;
		}

		/**
		 * Check if a password can be hashed with the current algorithm. The password must have at most PASSWORD_MAX_LENGTH bytes.
		 * For bcrypt, it must have at most 72 bytes and no NUL byte.
		 *
		 * @param Password $password Password to check.
		 * @return bool
		 */
		private static function isHashable(Password $password): bool {
			$value = (string) $password;
			if (self::getHashAlgorithm() !== \PASSWORD_BCRYPT)
				return \strlen($value) <= self::PASSWORD_MAX_LENGTH;

			return \strlen($value) <= self::BCRYPT_MAX_LENGTH && !\str_contains($value, "\0");
		}

		/**
		 * Check that a normalized e-mail address has a valid format and at most EMAIL_MAX_LENGTH characters.
		 *
		 * @param string $email Normalized e-mail address.
		 * @return bool
		 */
		private static function isValidEmail(string $email): bool {
			return \strlen($email) <= self::EMAIL_MAX_LENGTH && \filter_var($email, \FILTER_VALIDATE_EMAIL) !== false;
		}

		/**
		 * Trim an e-mail address and change it to lower case.
		 *
		 * @param string $email E-mail address.
		 * @return string
		 */
		private static function normalizeEmail(string $email): string {
			return \strtolower(\trim($email));
		}

		/**
		 * Generate a random token of 32 hexadecimal characters.
		 *
		 * @return string
		 */
		private static function generateToken(): string {
			return \bin2hex(\random_bytes(16));
		}

		/**
		 * Generate a random verification code of 8 digits.
		 *
		 * @return string
		 */
		private static function generateCode(): string {
			return \sprintf('%08d', \random_int(0, 99999999));
		}

		/**
		 * Get the SHA-256 hash of a token or code. The database stores only the hash.
		 *
		 * @param string $secret Token or code.
		 * @return string
		 */
		private static function hashSecret(string $secret): string {
			return \hash('sha256', $secret);
		}

		/**
		 * Convert a database value to an integer.
		 *
		 * @param mixed $value Database value.
		 * @return int Zero if the value is not numeric.
		 */
		private static function toInt(mixed $value): int {
			return \is_numeric($value) ? (int) $value : 0;
		}

		/**
		 * Convert a database value to a string.
		 *
		 * @param mixed $value Database value.
		 * @return string Empty string if the value is not scalar.
		 */
		private static function toString(mixed $value): string {
			return \is_scalar($value) ? (string) $value : '';
		}

		/**
		 * @var UserThrottle
		 */
		private UserThrottle $throttle;
	}
