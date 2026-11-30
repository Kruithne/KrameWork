<?php
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SQLiteMetaTable;
	use KrameWork\Security\Password;
	use KrameWork\Users\IUserMailer;
	use KrameWork\Users\LoginStatus;
	use KrameWork\Users\PasswordChangeStatus;
	use KrameWork\Users\PasswordResetStatus;
	use KrameWork\Users\RegisterStatus;
	use KrameWork\Users\Schema\DatabaseType;
	use KrameWork\Users\Schema\OAuthAccountsTable;
	use KrameWork\Users\Schema\OAuthStatesTable;
	use KrameWork\Users\Schema\UserAccountsTable;
	use KrameWork\Users\Schema\UserPermissionsTable;
	use KrameWork\Users\Schema\UserResetTokensTable;
	use KrameWork\Users\Schema\UserSessionsTable;
	use KrameWork\Users\Schema\UserThrottlesTable;
	use KrameWork\Users\Schema\UserVerificationCodesTable;
	use KrameWork\Users\SendCodeStatus;
	use KrameWork\Users\UserAccountFlags;
	use KrameWork\Users\UserManager;
	use KrameWork\Users\UserSessionManager;
	use KrameWork\Users\VerificationStatus;

	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SQLiteMetaTable.php');
	require_once(__DIR__ . '/../src/Users/UserManager.php');
	require_once(__DIR__ . '/../src/Users/UserSessionManager.php');
	require_once(__DIR__ . '/../src/Users/Schema/OAuthAccountsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/OAuthStatesTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserAccountsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserPermissionsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserResetTokensTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserSessionsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserThrottlesTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserVerificationCodesTable.php');

	class UserManagerTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that a new account cannot log in until it is verified.
		 */
		public function testNewAccountRequiresVerification() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			$result = $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$this->assertSame(LoginStatus::REQUIRES_VERIFICATION, $result->status);
			$this->assertSame($userID, $result->userID);
		}

		/**
		 * Test that the mailed verification code verifies the account, so the account can log in.
		 */
		public function testVerificationCodeVerifiesAccount() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			$result = $users->checkVerificationCode($this->mailer->token, $this->mailer->code);
			$this->assertSame(VerificationStatus::SUCCESS, $result->status);
			$this->assertSame($userID, $result->userID);
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that the e-mail address is matched without case and surrounding spaces.
		 */
		public function testEmailIsNormalized() {
			$users = $this->createManager();
			$users->register(' Foo@Bar.net ', new Password('hunter22'), '127.0.0.1');

			$this->assertTrue($users->emailInUse('foo@bar.net'));
			$this->assertSame(LoginStatus::REQUIRES_VERIFICATION, $users->verifyLogin('FOO@BAR.NET', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that registering an e-mail address that an account uses returns EMAIL_IN_USE with no user ID, and sends no code.
		 */
		public function testRegisterEmailInUseSendsNoCode() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$token = $this->mailer->token;

			$result = $users->register('Foo@Bar.net', new Password('hunter33'), '127.0.0.1');
			$this->assertSame(RegisterStatus::EMAIL_IN_USE, $result->status);
			$this->assertNull($result->userID);
			$this->assertSame($token, $this->mailer->token);
		}

		/**
		 * Test that a malformed or too long e-mail address creates no account and sends no code.
		 */
		public function testRegisterInvalidEmailCreatesNoAccount() {
			$users = $this->createManager();
			foreach (['foo@', 'foo bar@bar.net', \str_repeat('a', 64) . '@' . \str_repeat('b', 63) . '.' . \str_repeat('c', 63) . '.' . \str_repeat('d', 58) . '.net'] as $email) {
				$this->assertSame(RegisterStatus::INVALID_EMAIL, $users->register($email, new Password('hunter22'), '')->status, $email);
				$this->assertFalse($users->emailInUse($email), $email);
			}

			$this->assertSame('', $this->mailer->token);
		}

		/**
		 * Test that a password outside the password policy creates no account and sends no code.
		 */
		public function testRegisterInvalidPasswordCreatesNoAccount() {
			$users = $this->createManager();

			$this->assertSame(RegisterStatus::INVALID_PASSWORD, $users->register('foo@bar.net', new Password('hunter2'), '127.0.0.1')->status);
			$this->assertFalse($users->emailInUse('foo@bar.net'));
			$this->assertSame('', $this->mailer->token);
		}

		/**
		 * Test that rejected registrations count for the client address, and a registration over the limit gives THROTTLED and sends no code.
		 */
		public function testRegisterIsThrottledForClientAddress() {
			$users = $this->createManager();
			for ($i = 0; $i < UserManager::REGISTER_MAX_ATTEMPTS; $i++)
				$this->assertSame(RegisterStatus::INVALID_PASSWORD, $users->register('user' . $i . '@bar.net', new Password('short'), '127.0.0.1')->status);

			$this->assertSame(RegisterStatus::THROTTLED, $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
			$this->assertFalse($users->emailInUse('foo@bar.net'));
			$this->assertSame('', $this->mailer->token);
		}

		/**
		 * Test that the minimum password length counts Unicode characters, not bytes.
		 */
		public function testPasswordMinLengthCountsCharacters() {
			$users = $this->createManager();

			$this->assertFalse($users->isValidPassword(new Password(\str_repeat('é', UserManager::PASSWORD_MIN_LENGTH - 1))));
			$this->assertTrue($users->isValidPassword(new Password(\str_repeat('é', UserManager::PASSWORD_MIN_LENGTH))));
		}

		/**
		 * Test that a password longer than the maximum length is rejected and not truncated.
		 */
		public function testPasswordOverMaxLengthIsRejected() {
			$users = $this->createManager();

			$this->assertFalse($users->isValidPassword(new Password(\str_repeat('a', UserManager::PASSWORD_MAX_LENGTH + 1))));
		}

		/**
		 * Test that a login with a password over the maximum length gives INVALID_PASSWORD, for an account and for an e-mail address with no account.
		 */
		public function testLoginWithPasswordOverMaxLengthIsRejected() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$password = new Password(\str_repeat('a', UserManager::PASSWORD_MAX_LENGTH + 1));

			$this->assertSame(LoginStatus::INVALID_PASSWORD, $users->verifyLogin('foo@bar.net', $password, '127.0.0.1')->status);
			$this->assertSame(LoginStatus::INVALID_PASSWORD, $users->verifyLogin('none@bar.net', $password, '127.0.0.1')->status);
		}

		/**
		 * Test that a new account stores an Argon2id hash where PHP supports Argon2id.
		 */
		public function testNewPasswordHashIsArgon2id() {
			if (!\defined('PASSWORD_ARGON2ID'))
				$this->markTestSkipped('PHP has no Argon2id support');

			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			$hash = (string) $this->db->getValue('SELECT password FROM user_accounts WHERE id = ?', [$userID]);
			$this->assertSame(\PASSWORD_ARGON2ID, \password_get_info($hash)['algo']);
		}

		/**
		 * Test that an account with a stored bcrypt hash can still log in.
		 */
		public function testBcryptHashStillVerifies() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$this->db->execute('UPDATE user_accounts SET password = ? WHERE id = ?', [\password_hash('hunter22', \PASSWORD_BCRYPT), $userID]);

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that a login with a hash of an old algorithm or cost stores a hash of the current algorithm, and the password still works.
		 */
		public function testLoginRehashesOldHash() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$oldHash = \password_hash('hunter22', \PASSWORD_BCRYPT, ['cost' => 4]);
			$this->db->execute('UPDATE user_accounts SET password = ? WHERE id = ?', [$oldHash, $userID]);

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
			$hash = (string) $this->db->getValue('SELECT password FROM user_accounts WHERE id = ?', [$userID]);
			$this->assertFalse(Password::needsRehash($hash, \defined('PASSWORD_ARGON2ID') ? \PASSWORD_ARGON2ID : \PASSWORD_BCRYPT));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that an incorrect password is rejected and gives no user ID.
		 */
		public function testIncorrectPasswordIsRejected() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$result = $users->verifyLogin('foo@bar.net', new Password('wrong'), '127.0.0.1');
			$this->assertSame(LoginStatus::INVALID_PASSWORD, $result->status);
			$this->assertNull($result->userID);
		}

		/**
		 * Test that a login for an e-mail address with no account takes as long as a login with an incorrect password.
		 */
		public function testLoginWithNoAccountTakesPasswordCheckTime() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$this->assertGreaterThan($this->timeLogin($users, 'foo@bar.net') / 2, $this->timeLogin($users, 'none@bar.net'));
		}

		/**
		 * Test that a login for an OAuth account takes as long as a login with an incorrect password.
		 */
		public function testLoginWithOAuthAccountTakesPasswordCheckTime() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$this->db->execute('INSERT INTO user_accounts (email, password, flags, registered) VALUES (?, ?, ?, ?)', ['oauth@bar.net', '', UserAccountFlags::OAUTH_ACCOUNT, \time()]);

			$this->assertGreaterThan($this->timeLogin($users, 'foo@bar.net') / 2, $this->timeLogin($users, 'oauth@bar.net'));
		}

		/**
		 * Test that the verification is locked after the maximum number of incorrect codes, so the correct code no longer works.
		 */
		public function testVerificationIsLockedAfterMaxAttempts() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$this->useAllAttempts($users);

			$this->assertSame(VerificationStatus::TOO_MANY_ATTEMPTS, $users->checkVerificationCode($this->mailer->token, $this->mailer->code)->status);
		}

		/**
		 * Test that a login after the maximum number of incorrect codes gives no new code, so the attempt count does not reset.
		 */
		public function testCreateVerificationAfterMaxAttemptsSendsNoCode() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$this->useAllAttempts($users);
			$code = $this->mailer->code;

			$token = $users->createVerification($userID);
			$this->assertSame($code, $this->mailer->code);
			$this->assertSame(VerificationStatus::TOO_MANY_ATTEMPTS, $users->checkVerificationCode($token, $code)->status);
		}

		/**
		 * Test that createVerification() for an open verification gives a new token for the same code, and sends no code.
		 */
		public function testCreateVerificationKeepsOpenVerification() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$oldToken = $this->mailer->token;

			$token = $users->createVerification($userID);
			$this->assertSame($oldToken, $this->mailer->token);
			$this->assertSame(VerificationStatus::INVALID_CODE, $users->checkVerificationCode($oldToken, $this->mailer->code)->status);
			$this->assertSame(VerificationStatus::SUCCESS, $users->checkVerificationCode($token, $this->mailer->code)->status);
		}

		/**
		 * Test that a verification code older than the verification lifetime is rejected.
		 */
		public function testExpiredVerificationCodeIsRejected() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$this->expireVerifications();

			$this->assertSame(VerificationStatus::CODE_EXPIRED, $users->checkVerificationCode($this->mailer->token, $this->mailer->code)->status);
		}

		/**
		 * Test that createVerification() for an expired verification sends a new code that verifies the account.
		 */
		public function testCreateVerificationReplacesExpiredVerification() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$oldToken = $this->mailer->token;
			$this->expireVerifications();

			$token = $users->createVerification($userID);
			$this->assertSame($token, $this->mailer->token);
			$this->assertNotSame($oldToken, $token);
			$this->assertSame(VerificationStatus::SUCCESS, $users->checkVerificationCode($token, $this->mailer->code)->status);
		}

		/**
		 * Test that a verification code has 8 digits.
		 */
		public function testVerificationCodeHasEightDigits() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$this->assertMatchesRegularExpression('/^\d{8}$/', $this->mailer->code);
		}

		/**
		 * Test that a new token for an open verification works with the same code, and the old token does not.
		 */
		public function testGetVerificationTokenReplacesToken() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$oldToken = $this->mailer->token;

			$token = $users->getVerificationToken($userID);
			$this->assertSame(VerificationStatus::INVALID_CODE, $users->checkVerificationCode($oldToken, $this->mailer->code)->status);
			$this->assertSame(VerificationStatus::SUCCESS, $users->checkVerificationCode((string) $token, $this->mailer->code)->status);
		}

		/**
		 * Test that a verification code is not sent again within the send interval.
		 */
		public function testVerificationCodeResendIsThrottled() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$this->assertSame(SendCodeStatus::THROTTLED, $users->sendVerificationCode($this->mailer->token));
			$this->assertSame(SendCodeStatus::SUCCESS, $users->sendVerificationCode($this->mailer->token, true));
		}

		/**
		 * Test that a resent verification code verifies the account and the old code does not.
		 */
		public function testResentVerificationCodeReplacesCode() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$oldCode = $this->mailer->code;

			$users->sendVerificationCode($this->mailer->token, true);
			$wrong = $oldCode === $this->mailer->code ? '00000' : $oldCode;
			$this->assertSame(VerificationStatus::INVALID_CODE, $users->checkVerificationCode($this->mailer->token, $wrong)->status);
			$this->assertSame(VerificationStatus::SUCCESS, $users->checkVerificationCode($this->mailer->token, $this->mailer->code)->status);
		}

		/**
		 * Test that the database does not contain the verification token or code that is sent to the user.
		 */
		public function testVerificationSecretsAreNotStored() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$this->assertNull($this->db->getValue('SELECT 1 FROM user_verification_codes WHERE token = ? OR code = ?', [$this->mailer->token, $this->mailer->code]));
		}

		/**
		 * Test that the database does not contain the password reset token that is sent to the user.
		 */
		public function testPasswordResetTokenIsNotStored() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$this->assertNull($this->db->getValue('SELECT 1 FROM user_reset_tokens WHERE reset_token = ?', [$this->mailer->resetToken]));
		}

		/**
		 * Test that a password reset sets the new password and removes the forced reset flag.
		 */
		public function testPasswordResetSetsNewPassword() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$users->setFlag($userID, UserAccountFlags::FORCE_PASSWORD_RESET, true);

			$this->assertSame(PasswordResetStatus::SUCCESS, $users->requestPasswordReset('foo@bar.net', '127.0.0.1'));
			$this->assertSame(PasswordResetStatus::SUCCESS, $users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'))->status);

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('newpass1'), '127.0.0.1')->status);
			$this->assertSame(LoginStatus::INVALID_PASSWORD, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that a successful password reset returns the ID of the account.
		 */
		public function testPasswordResetReturnsUserID() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$this->assertSame($userID, $users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'))->userID);
		}

		/**
		 * Test that a password reset verifies an account that is not verified, so the account can log in.
		 */
		public function testPasswordResetVerifiesAccount() {
			$users = $this->createManager();
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('newpass1'), '127.0.0.1')->status);
		}

		/**
		 * Test that a password reset token can be used one time only.
		 */
		public function testPasswordResetTokenIsSingleUse() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'));
			$this->assertSame(PasswordResetStatus::INVALID_TOKEN, $users->applyPasswordReset($this->mailer->resetToken, new Password('otherpass'))->status);
		}

		/**
		 * Test that a password reset with a password outside the password policy gives INVALID_PASSWORD and keeps the token valid.
		 */
		public function testPasswordResetWithInvalidPasswordKeepsToken() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$this->assertSame(PasswordResetStatus::INVALID_PASSWORD, $users->applyPasswordReset($this->mailer->resetToken, new Password('short'))->status);
			$this->assertSame(PasswordResetStatus::SUCCESS, $users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'))->status);
		}

		/**
		 * Test that a password reset ends all sessions of the account.
		 */
		public function testPasswordResetEndsSessions() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$sessions = new UserSessionManager($this->db);
			$session = $sessions->create($userID);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'));
			$this->assertNull($sessions->get($session->sessionID));
		}

		/**
		 * Test that a password reset sends one password change notification.
		 */
		public function testPasswordResetSendsNotification() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'));
			$this->assertSame(1, $this->mailer->changedCount);
		}

		/**
		 * Test that a password change with the correct current password sets the new password.
		 */
		public function testChangePasswordSetsNewPassword() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);

			$this->assertSame(PasswordChangeStatus::SUCCESS, $users->changePassword($userID, new Password('hunter22'), new Password('newpass1')));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('newpass1'), '127.0.0.1')->status);
			$this->assertSame(LoginStatus::INVALID_PASSWORD, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that a password change ends all sessions of the account.
		 */
		public function testChangePasswordEndsSessions() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$sessions = new UserSessionManager($this->db);
			$first = $sessions->create($userID);
			$second = $sessions->create($userID);

			$users->changePassword($userID, new Password('hunter22'), new Password('newpass1'));
			$this->assertNull($sessions->get($first->sessionID));
			$this->assertNull($sessions->get($second->sessionID));
		}

		/**
		 * Test that a password change sends one password change notification.
		 */
		public function testChangePasswordSendsNotification() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);

			$users->changePassword($userID, new Password('hunter22'), new Password('newpass1'));
			$this->assertSame(1, $this->mailer->changedCount);
		}

		/**
		 * Test that a password change removes the forced reset flag, so the account can log in.
		 */
		public function testChangePasswordClearsForcedReset() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$users->setFlag($userID, UserAccountFlags::FORCE_PASSWORD_RESET, true);

			$users->changePassword($userID, new Password('hunter22'), new Password('newpass1'));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('newpass1'), '127.0.0.1')->status);
		}

		/**
		 * Test that a password change makes the open password reset token invalid.
		 */
		public function testChangePasswordInvalidatesResetToken() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->changePassword($userID, new Password('hunter22'), new Password('newpass1'));
			$this->assertSame(PasswordResetStatus::INVALID_TOKEN, $users->applyPasswordReset($this->mailer->resetToken, new Password('otherpass'))->status);
		}

		/**
		 * Test that a password change with an incorrect current password gives INVALID_PASSWORD and changes nothing.
		 */
		public function testChangePasswordWithIncorrectPasswordChangesNothing() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			$sessions = new UserSessionManager($this->db);
			$session = $sessions->create($userID);

			$this->assertSame(PasswordChangeStatus::INVALID_PASSWORD, $users->changePassword($userID, new Password('wrong'), new Password('newpass1')));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
			$this->assertNotNull($sessions->get($session->sessionID));
			$this->assertSame(0, $this->mailer->changedCount);
		}

		/**
		 * Test that a new password outside the password policy gives INVALID_NEW_PASSWORD and keeps the current password.
		 */
		public function testChangePasswordWithInvalidNewPasswordKeepsPassword() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);

			$this->assertSame(PasswordChangeStatus::INVALID_NEW_PASSWORD, $users->changePassword($userID, new Password('hunter22'), new Password('short')));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that a password change after the maximum number of incorrect current passwords is throttled, also with the correct password.
		 */
		public function testChangePasswordIsThrottledAfterMaxAttempts() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			for ($i = 0; $i < UserManager::LOGIN_MAX_ATTEMPTS; $i++)
				$this->assertSame(PasswordChangeStatus::INVALID_PASSWORD, $users->changePassword($userID, new Password('wrong'), new Password('newpass1')));

			$this->assertSame(PasswordChangeStatus::THROTTLED, $users->changePassword($userID, new Password('hunter22'), new Password('newpass1')));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that a correct password change clears the count of incorrect current passwords.
		 */
		public function testChangePasswordClearsAttempts() {
			$users = $this->createManager();
			$userID = $this->createVerifiedAccount($users);
			for ($i = 1; $i < UserManager::LOGIN_MAX_ATTEMPTS; $i++)
				$users->changePassword($userID, new Password('wrong'), new Password('newpass1'));

			$this->assertSame(PasswordChangeStatus::SUCCESS, $users->changePassword($userID, new Password('hunter22'), new Password('newpass1')));
			for ($i = 0; $i < UserManager::LOGIN_MAX_ATTEMPTS; $i++)
				$this->assertSame(PasswordChangeStatus::INVALID_PASSWORD, $users->changePassword($userID, new Password('wrong'), new Password('newpass2')));
		}

		/**
		 * Test that a password change for an OAuth account gives OAUTH_ACCOUNT.
		 */
		public function testChangePasswordOfOAuthAccountIsRejected() {
			$users = $this->createManager();
			$this->db->execute('INSERT INTO user_accounts (email, password, flags, registered) VALUES (?, ?, ?, ?)', ['oauth@bar.net', '', UserAccountFlags::OAUTH_ACCOUNT, \time()]);
			$userID = (int) $this->db->getLastInsertID();

			$this->assertSame(PasswordChangeStatus::OAUTH_ACCOUNT, $users->changePassword($userID, new Password(''), new Password('newpass1')));
		}

		/**
		 * Test that password reset requests over the client address limit give THROTTLED and send no token.
		 */
		public function testPasswordResetRequestIsThrottledForClientAddress() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			for ($i = 0; $i < UserManager::RESET_ADDRESS_MAX_ATTEMPTS; $i++)
				$this->assertSame(PasswordResetStatus::NO_ACCOUNT, $users->requestPasswordReset('user' . $i . '@bar.net', '127.0.0.1'));

			$this->assertSame(PasswordResetStatus::THROTTLED, $users->requestPasswordReset('foo@bar.net', '127.0.0.1'));
			$this->assertSame('', $this->mailer->resetToken);
		}

		/**
		 * Test that a second password reset request within the send interval is throttled.
		 */
		public function testPasswordResetRequestIsThrottled() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);

			$this->assertSame(PasswordResetStatus::SUCCESS, $users->requestPasswordReset('foo@bar.net', '127.0.0.1'));
			$this->assertSame(PasswordResetStatus::THROTTLED, $users->requestPasswordReset('foo@bar.net', '127.0.0.1'));
		}

		/**
		 * Test that a verification code that a parallel request used is rejected, so a code verifies one time only.
		 */
		public function testParallelVerificationCodeIsSingleUse() {
			$users = null;
			$users = $this->createManager(function () use (&$users) {
				$this->assertSame(VerificationStatus::SUCCESS, $users->checkVerificationCode($this->mailer->token, $this->mailer->code)->status);
			});
			$users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1');

			$this->assertSame(VerificationStatus::INVALID_CODE, $users->checkVerificationCode($this->mailer->token, $this->mailer->code)->status);
		}

		/**
		 * Test that a permission is given only to the account it is set on, and that ALL_PERMISSIONS gives every permission.
		 */
		public function testPermissions() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$adminID = $users->register('admin@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			$users->setPermission($userID, 1, true);
			$users->setFlag($adminID, UserAccountFlags::ALL_PERMISSIONS, true);

			$this->assertTrue($users->hasPermission($userID, 1));
			$this->assertFalse($users->hasPermission($userID, 2));
			$this->assertTrue($users->hasPermission($adminID, 2));

			$users->setPermission($userID, 1, false);
			$this->assertFalse($users->hasPermission($userID, 1));
		}

		/**
		 * Test that a disabled account has no permissions, also with ALL_PERMISSIONS.
		 */
		public function testDisabledAccountHasNoPermissions() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			$users->setPermission($userID, 1, true);
			$users->setFlag($userID, UserAccountFlags::ALL_PERMISSIONS, true);
			$users->setFlag($userID, UserAccountFlags::ACCOUNT_DISABLED, true);

			$this->assertFalse($users->hasPermission($userID, 1));
		}

		/**
		 * Test that deleting an account removes its rows from all user tables, and keeps the rows of other accounts.
		 */
		public function testDeleteAccountRemovesUserData() {
			$users = $this->createManager();
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$otherID = $users->register('other@bar.net', new Password('hunter22'), '127.0.0.1')->userID;

			foreach ([$userID, $otherID] as $id) {
				$users->setPermission($id, 1, true);
				$users->requestPasswordResetByID($id);
				$this->db->execute('INSERT INTO user_sessions (session_id, user_id, created, updated, last_active) VALUES (?, ?, ?, ?, ?)', ['session' . $id, $id, \time(), \time(), \time()]);
				$this->db->execute('INSERT INTO oauth_accounts (provider, provider_user_id, user_id, linked) VALUES (?, ?, ?, ?)', ['google', 'subject' . $id, $id, \time()]);
				$this->db->execute('INSERT INTO oauth_states (state, provider, redirect_uri, created, code_verifier, user_id) VALUES (?, ?, ?, ?, ?, ?)', ['state' . $id, 'google', 'https://bar.net/callback', \time(), 'verifier', $id]);
			}

			$this->assertTrue($users->deleteAccount($userID));

			$tables = ['user_accounts' => 'id', 'user_sessions' => 'user_id', 'user_permissions' => 'user_id', 'user_verification_codes' => 'user_id', 'user_reset_tokens' => 'user_id', 'oauth_accounts' => 'user_id', 'oauth_states' => 'user_id'];
			foreach ($tables as $table => $column) {
				$this->assertNull($this->db->getValue('SELECT 1 FROM ' . $table . ' WHERE ' . $column . ' = ?', [$userID]), $table);
				$this->assertNotNull($this->db->getValue('SELECT 1 FROM ' . $table . ' WHERE ' . $column . ' = ?', [$otherID]), $table);
			}
		}

		/**
		 * Test that a login after the maximum number of failed logins for an e-mail address is throttled, also with the correct password.
		 */
		public function testLoginIsThrottledAfterMaxAttempts() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$this->failLogins($users, 'foo@bar.net', UserManager::LOGIN_MAX_ATTEMPTS);

			$this->assertSame(LoginStatus::THROTTLED, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '10.0.0.1')->status);
		}

		/**
		 * Test that logins for an e-mail address with no account are throttled, so the throttle does not show if an account exists.
		 */
		public function testLoginWithNoAccountIsThrottled() {
			$users = $this->createManager();
			$this->failLogins($users, 'none@bar.net', UserManager::LOGIN_MAX_ATTEMPTS);

			$this->assertSame(LoginStatus::THROTTLED, $users->verifyLogin('none@bar.net', new Password('wrong'), '10.0.0.1')->status);
		}

		/**
		 * Test that after the maximum number of failed logins from a client address, logins from that address are throttled for other e-mail addresses.
		 */
		public function testLoginIsThrottledForClientAddress() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			for ($i = 0; $i < UserManager::LOGIN_ADDRESS_MAX_ATTEMPTS; $i++)
				$this->assertSame(LoginStatus::NO_ACCOUNT, $users->verifyLogin('user' . $i . '@bar.net', new Password('wrong'), '127.0.0.1')->status);

			$this->assertSame(LoginStatus::THROTTLED, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
		}

		/**
		 * Test that an empty client address skips the client address limit.
		 */
		public function testEmptyClientAddressIsNotThrottled() {
			$users = $this->createManager();
			for ($i = 0; $i <= UserManager::LOGIN_ADDRESS_MAX_ATTEMPTS; $i++)
				$this->assertSame(LoginStatus::NO_ACCOUNT, $users->verifyLogin('user' . $i . '@bar.net', new Password('wrong'), '')->status);
		}

		/**
		 * Test that a correct login clears the failed logins of the e-mail address.
		 */
		public function testCorrectLoginClearsAttempts() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$this->failLogins($users, 'foo@bar.net', UserManager::LOGIN_MAX_ATTEMPTS - 1);

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '10.0.0.1')->status);
			$this->failLogins($users, 'foo@bar.net', UserManager::LOGIN_MAX_ATTEMPTS);
		}

		/**
		 * Test that a correct login is not counted for the client address, so only failed logins are counted.
		 */
		public function testCorrectLoginIsNotCountedForClientAddress() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			for ($i = 1; $i < UserManager::LOGIN_ADDRESS_MAX_ATTEMPTS; $i++)
				$users->verifyLogin('user' . $i . '@bar.net', new Password('wrong'), '127.0.0.1');

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '127.0.0.1')->status);
			$this->assertSame(LoginStatus::NO_ACCOUNT, $users->verifyLogin('other@bar.net', new Password('wrong'), '127.0.0.1')->status);
		}

		/**
		 * Test that the login throttle ends when the attempt window ends.
		 */
		public function testLoginThrottleEndsAfterWindow() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$this->failLogins($users, 'foo@bar.net', UserManager::LOGIN_MAX_ATTEMPTS);
			$this->db->execute('UPDATE user_throttles SET expires = expires - ?', [UserManager::LOGIN_ATTEMPT_WINDOW]);

			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('hunter22'), '10.0.0.1')->status);
		}

		/**
		 * Test that a password reset clears the failed logins of the e-mail address of the account.
		 */
		public function testPasswordResetClearsLoginAttempts() {
			$users = $this->createManager();
			$this->createVerifiedAccount($users);
			$this->failLogins($users, 'foo@bar.net', UserManager::LOGIN_MAX_ATTEMPTS);
			$users->requestPasswordReset('foo@bar.net', '127.0.0.1');

			$users->applyPasswordReset($this->mailer->resetToken, new Password('newpass1'));
			$this->assertSame(LoginStatus::SUCCESS, $users->verifyLogin('foo@bar.net', new Password('newpass1'), '10.0.0.1')->status);
		}

		/**
		 * Give incorrect codes for the mailed verification token until the verification is locked.
		 * @param UserManager $users User manager.
		 */
		private function useAllAttempts(UserManager $users): void {
			for ($i = 1; $i < UserManager::VERIFY_MAX_ATTEMPTS; $i++)
				$this->assertSame(VerificationStatus::INVALID_CODE, $users->checkVerificationCode($this->mailer->token, '10000')->status);

			$this->assertSame(VerificationStatus::TOO_MANY_ATTEMPTS, $users->checkVerificationCode($this->mailer->token, '10000')->status);
		}

		/**
		 * Give failed logins for an e-mail address, each from a different client address. Each login must not be throttled.
		 * @param UserManager $users User manager.
		 * @param string $email E-mail address of the logins.
		 * @param int $count Number of failed logins.
		 */
		private function failLogins(UserManager $users, string $email, int $count): void {
			for ($i = 0; $i < $count; $i++)
				$this->assertNotSame(LoginStatus::THROTTLED, $users->verifyLogin($email, new Password('wrong'), '10.0.1.' . $i)->status);
		}

		/**
		 * Move the creation time of all verifications back by the verification lifetime.
		 */
		private function expireVerifications(): void {
			$this->db->execute('UPDATE user_verification_codes SET created = created - ?', [UserManager::VERIFY_LIFETIME]);
		}

		/**
		 * Get the time of a login attempt with an incorrect password.
		 * @param UserManager $users User manager.
		 * @param string $email E-mail address of the login attempt.
		 * @return int Time in nanoseconds.
		 */
		private function timeLogin(UserManager $users, string $email): int {
			$start = \hrtime(true);
			$users->verifyLogin($email, new Password('wrong'), '127.0.0.1');
			return \hrtime(true) - $start;
		}

		/**
		 * Register an account with the address foo@bar.net and verify it.
		 * @param UserManager $users User manager.
		 * @return int ID of the account.
		 */
		private function createVerifiedAccount(UserManager $users): int {
			$userID = $users->register('foo@bar.net', new Password('hunter22'), '127.0.0.1')->userID;
			$users->checkVerificationCode($this->mailer->token, $this->mailer->code);
			return $userID;
		}

		/**
		 * Create a user manager on a new in-memory database.
		 * @param \Closure|null $race Runs one time before the first transaction, to simulate a parallel request.
		 * @return UserManager
		 */
		private function createManager(?\Closure $race = null): UserManager {
			$db = $this->db = new class(new ConnectionString('sqlite::memory:'), Database::DB_DRIVER_PDO) extends Database {
				public ?\Closure $race = null;

				function beginTransaction(): bool {
					$race = $this->race;
					$this->race = null;
					$race?->__invoke($this);
					return parent::beginTransaction();
				}
			};
			$meta = new SQLiteMetaTable($db);
			(new UserAccountsTable($db, $meta, DatabaseType::SQLITE))->create();
			(new UserVerificationCodesTable($db, $meta))->create();
			(new UserResetTokensTable($db, $meta))->create();
			(new UserPermissionsTable($db, $meta))->create();
			(new UserSessionsTable($db, $meta))->create();
			(new OAuthAccountsTable($db, $meta))->create();
			(new OAuthStatesTable($db, $meta))->create();
			(new UserThrottlesTable($db, $meta))->create();

			$this->mailer = new class implements IUserMailer {
				public string $token = '';
				public string $code = '';
				public string $resetToken = '';
				public int $changedCount = 0;

				public function sendVerificationCode(int $userID, string $email, string $token, string $code): void {
					$this->token = $token;
					$this->code = $code;
				}

				public function sendPasswordReset(int $userID, string $email, string $token): void {
					$this->resetToken = $token;
				}

				public function sendPasswordChanged(int $userID, string $email): void {
					$this->changedCount++;
				}
			};

			$db->race = $race;
			return new UserManager($db, $this->mailer);
		}

		private IUserMailer $mailer;
		private Database $db;
	}
