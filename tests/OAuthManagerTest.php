<?php
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SQLiteMetaTable;
	use KrameWork\Security\Password;
	use KrameWork\Users\IUserMailer;
	use KrameWork\Users\OAuth\OAuthManager;
	use KrameWork\Users\OAuth\OAuthProvider;
	use KrameWork\Users\OAuth\OAuthResult;
	use KrameWork\Users\OAuth\OAuthStatus;
	use KrameWork\Users\Schema\OAuthAccountsTable;
	use KrameWork\Users\Schema\OAuthStatesTable;
	use KrameWork\Users\Schema\DatabaseType;
	use KrameWork\Users\Schema\UserAccountsTable;
	use KrameWork\Users\Schema\UserVerificationCodesTable;
	use KrameWork\Users\UserAccountFlags;
	use KrameWork\Users\UserManager;

	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SQLiteMetaTable.php');
	require_once(__DIR__ . '/../src/Users/UserManager.php');
	require_once(__DIR__ . '/../src/Users/OAuth/OAuthManager.php');
	require_once(__DIR__ . '/../src/Users/Schema/OAuthAccountsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/OAuthStatesTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserAccountsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserVerificationCodesTable.php');

	class OAuthManagerTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that a new identity creates an account, and that the next login with that identity uses the same account.
		 */
		public function testNewIdentityCreatesAccount() {
			$oauth = $this->createManager();

			$first = $this->login($oauth, 'google', $this->createClaims());
			$this->assertSame(OAuthStatus::SUCCESS, $first->status);
			$this->assertTrue($first->registered);

			$second = $this->login($oauth, 'google', $this->createClaims());
			$this->assertSame(OAuthStatus::SUCCESS, $second->status);
			$this->assertFalse($second->registered);
			$this->assertSame($first->userID, $second->userID);
		}

		/**
		 * Test that a state token can be used one time only.
		 */
		public function testStateIsSingleUse() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $query['nonce']]))];

			$this->assertSame(OAuthStatus::SUCCESS, $oauth->callback($query['state'], 'code')->status);
			$this->assertSame(OAuthStatus::INVALID_STATE, $oauth->callback($query['state'], 'code')->status);
		}

		/**
		 * Test that a callback is rejected when the browser has no state cookie, so a callback link from a different browser does not log in.
		 */
		public function testCallbackWithoutStateCookieIsRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $query['nonce']]))];
			unset($_COOKIE[OAuthManager::STATE_COOKIE_NAME]);

			$this->assertSame(OAuthStatus::INVALID_STATE, $oauth->callback($query['state'], 'code')->status);
		}

		/**
		 * Test that a callback is rejected when its state is not the state in the cookie of the browser.
		 */
		public function testCallbackWithStateOfOtherBrowserIsRejected() {
			$oauth = $this->createManager();
			$attacker = $this->start($oauth, 'google');
			$this->start($oauth, 'google');
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $attacker['nonce']]))];

			$this->assertSame(OAuthStatus::INVALID_STATE, $oauth->callback($attacker['state'], 'code')->status);
		}

		/**
		 * Test that an ID token with the nonce of a different login is rejected.
		 */
		public function testNonceOfOtherLoginIsRejected() {
			$oauth = $this->createManager();
			$other = $this->start($oauth, 'google');
			$query = $this->start($oauth, 'google');
			$token = $this->createToken($this->createClaims(['nonce' => $other['nonce']]));

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->callbackWithToken($oauth, $query['state'], $token)->status);
		}

		/**
		 * Test that an ID token without a nonce is rejected.
		 */
		public function testMissingNonceIsRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$token = $this->createToken($this->createClaims());

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->callbackWithToken($oauth, $query['state'], $token)->status);
		}

		/**
		 * Test that the token request sends the code verifier that matches the code challenge of the authorization URL.
		 */
		public function testCodeVerifierMatchesChallenge() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$oauth->callback($query['state'], 'code');

			$this->assertSame('S256', $query['code_challenge_method']);
			$this->assertSame($query['code_challenge'], self::encode(\hash('sha256', (string) $oauth->codeVerifier, true)));
		}

		/**
		 * Test that an ID token for a different client is rejected.
		 */
		public function testWrongAudienceIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['aud' => 'other-client']);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an expired ID token is rejected.
		 */
		public function testExpiredTokenIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['exp' => \time() - OAuthManager::CLOCK_SKEW - 1]);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an ID token is accepted when it expired less than CLOCK_SKEW seconds ago.
		 */
		public function testExpiryAllowsClockSkew() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['exp' => \time() - OAuthManager::CLOCK_SKEW + 10]);

			$this->assertSame(OAuthStatus::SUCCESS, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an ID token issued in the future is rejected.
		 */
		public function testFutureIssueTimeIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['iat' => \time() + OAuthManager::CLOCK_SKEW + 10]);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an ID token without an issue time is rejected.
		 */
		public function testMissingIssueTimeIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['iat']);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an ID token that is not valid yet is rejected.
		 */
		public function testFutureNotBeforeIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['nbf' => \time() + OAuthManager::CLOCK_SKEW + 10]);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that a Microsoft ID token is accepted when its issuer contains the tenant ID of the token.
		 */
		public function testMicrosoftTenantIssuerIsAccepted() {
			$oauth = $this->createManager();
			$tenant = '9188040d-6c67-4c5b-b112-36a304b66dad';
			$claims = $this->createClaims(['iss' => 'https://login.microsoftonline.com/' . $tenant . '/v2.0', 'tid' => $tenant, 'xms_edov' => true]);

			$this->assertSame(OAuthStatus::SUCCESS, $this->login($oauth, 'microsoft', $claims)->status);
		}

		/**
		 * Test that a Microsoft ID token without the xms_edov claim is rejected, because Microsoft does not verify the email claim.
		 */
		public function testMicrosoftEmailWithoutDomainVerificationIsRejected() {
			$oauth = $this->createManager();
			$tenant = '9188040d-6c67-4c5b-b112-36a304b66dad';
			$claims = $this->createClaims(['iss' => 'https://login.microsoftonline.com/' . $tenant . '/v2.0', 'tid' => $tenant]);

			$this->assertSame(OAuthStatus::EMAIL_NOT_VERIFIED, $this->login($oauth, 'microsoft', $claims)->status);
		}

		/**
		 * Test that a Microsoft ID token is rejected when its issuer contains a different tenant ID than the token.
		 */
		public function testMicrosoftOtherTenantIssuerIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['iss' => 'https://login.microsoftonline.com/other/v2.0', 'tid' => '9188040d-6c67-4c5b-b112-36a304b66dad']);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'microsoft', $claims)->status);
		}

		/**
		 * Test that a Microsoft ID token is rejected when its tenant ID is not a GUID.
		 */
		public function testMicrosoftNonGUIDTenantIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['iss' => 'https://login.microsoftonline.com/other/v2.0', 'tid' => 'other']);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'microsoft', $claims)->status);
		}

		/**
		 * Test that an identity with the e-mail address of a password account does not log in to that account.
		 */
		public function testEmailOfPasswordAccountIsRejected() {
			$oauth = $this->createManager();
			$this->users->register('foo@bar.net', new Password('hunter22'), '');

			$this->assertSame(OAuthStatus::EMAIL_IN_USE, $this->login($oauth, 'google', $this->createClaims())->status);
		}

		/**
		 * Test that an identity linked to a password account logs in to that account.
		 */
		public function testLinkedIdentityLogsInToAccount() {
			$oauth = $this->createManager();
			$userID = $this->users->register('foo@bar.net', new Password('hunter22'), '')->userID;

			$link = $this->link($oauth, $userID, $userID);
			$this->assertSame(OAuthStatus::SUCCESS, $link->status);
			$this->assertTrue($link->linked);
			$this->assertSame($userID, $link->userID);

			$login = $this->login($oauth, 'google', $this->createClaims());
			$this->assertSame(OAuthStatus::SUCCESS, $login->status);
			$this->assertSame($userID, $login->userID);
		}

		/**
		 * Test that a link is rejected when the callback has a different user ID than the link URL.
		 */
		public function testLinkForOtherUserIsRejected() {
			$oauth = $this->createManager();
			$userID = $this->users->register('foo@bar.net', new Password('hunter22'), '')->userID;
			$otherID = $this->users->register('other@bar.net', new Password('hunter22'), '')->userID;

			$this->assertSame(OAuthStatus::INVALID_STATE, $this->link($oauth, $userID, $otherID)->status);
			$this->assertSame([], $oauth->getLinkedProviders($userID));
		}

		/**
		 * Test that an identity linked to an account cannot be linked to a different account.
		 */
		public function testLinkOfIdentityInUseIsRejected() {
			$oauth = $this->createManager();
			$this->login($oauth, 'google', $this->createClaims());
			$userID = $this->users->register('other@bar.net', new Password('hunter22'), '')->userID;

			$this->assertSame(OAuthStatus::IDENTITY_IN_USE, $this->link($oauth, $userID, $userID)->status);
		}

		/**
		 * Test that an unlinked identity does not log in to the password account.
		 */
		public function testUnlinkRemovesIdentity() {
			$oauth = $this->createManager();
			$userID = $this->users->register('foo@bar.net', new Password('hunter22'), '')->userID;
			$this->link($oauth, $userID, $userID);

			$this->assertTrue($oauth->unlink($userID, 'google'));
			$this->assertSame(OAuthStatus::EMAIL_IN_USE, $this->login($oauth, 'google', $this->createClaims())->status);
		}

		/**
		 * Test that the last identity of an OAuth account is not removed, because the account has no password.
		 */
		public function testUnlinkKeepsLastIdentityOfOAuthAccount() {
			$oauth = $this->createManager();
			$userID = $this->login($oauth, 'google', $this->createClaims())->userID;

			$this->assertFalse($oauth->unlink($userID, 'google'));
			$this->assertSame(['google'], $oauth->getLinkedProviders($userID));
		}

		/**
		 * Test that an identity whose account was deleted without its link creates a new account.
		 */
		public function testIdentityOfDeletedAccountCreatesNewAccount() {
			$oauth = $this->createManager();
			$userID = $this->login($oauth, 'google', $this->createClaims())->userID;
			$this->db->execute('DELETE FROM user_accounts WHERE id = ?', [$userID]);

			$result = $this->login($oauth, 'google', $this->createClaims());
			$this->assertSame(OAuthStatus::SUCCESS, $result->status);
			$this->assertTrue($result->registered);
		}

		/**
		 * Test that an identity with an unverified e-mail address is rejected.
		 */
		public function testUnverifiedEmailIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['email_verified' => false]);

			$this->assertSame(OAuthStatus::EMAIL_NOT_VERIFIED, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an identity without an email_verified claim is rejected.
		 */
		public function testMissingEmailVerifiedIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['email_verified']);

			$this->assertSame(OAuthStatus::EMAIL_NOT_VERIFIED, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an email_verified claim with the string "false" is rejected.
		 */
		public function testStringFalseEmailVerifiedIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['email_verified' => 'false']);

			$this->assertSame(OAuthStatus::EMAIL_NOT_VERIFIED, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that a provider without a verification claim accepts the e-mail address without a check.
		 */
		public function testProviderWithoutVerificationClaimTrustsEmail() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['email_verified']);

			$this->assertSame(OAuthStatus::SUCCESS, $this->login($oauth, 'trusted', $claims)->status);
		}

		/**
		 * Test that an unverified e-mail address from the UserInfo endpoint is rejected.
		 */
		public function testUnverifiedUserInfoEmailIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['email'], $claims['email_verified']);
			$oauth->userInfo = (object) ['sub' => 'subject', 'email' => 'foo@bar.net'];

			$this->assertSame(OAuthStatus::EMAIL_NOT_VERIFIED, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that the e-mail address is read from the UserInfo endpoint when the ID token has no e-mail address.
		 */
		public function testEmailIsReadFromUserInfo() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['email'], $claims['email_verified']);
			$oauth->userInfo = (object) ['sub' => 'subject', 'email' => 'foo@bar.net', 'email_verified' => true];

			$result = $this->login($oauth, 'google', $claims);
			$this->assertSame(OAuthStatus::SUCCESS, $result->status);
			$this->assertTrue($this->users->emailInUse('foo@bar.net'));
		}

		/**
		 * Test that UserInfo claims for a different subject are not used.
		 */
		public function testUserInfoForOtherSubjectIsIgnored() {
			$oauth = $this->createManager();
			$claims = $this->createClaims();
			unset($claims['email'], $claims['email_verified']);
			$oauth->userInfo = (object) ['sub' => 'other', 'email' => 'foo@bar.net'];

			$this->assertSame(OAuthStatus::MISSING_EMAIL, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an ID token with claims that do not match the signature is rejected.
		 */
		public function testChangedClaimsAreRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$claims = $this->createClaims(['nonce' => $query['nonce']]);
			$parts = \explode('.', $this->createToken($claims));
			$parts[1] = self::encode(\json_encode(\array_merge($claims, ['sub' => 'other'])));

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->callbackWithToken($oauth, $query['state'], \implode('.', $parts))->status);
		}

		/**
		 * Test that an unsigned ID token is rejected.
		 */
		public function testUnsignedTokenIsRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$token = self::encode(\json_encode(['alg' => 'none'])) . '.' . self::encode(\json_encode($this->createClaims(['nonce' => $query['nonce']]))) . '.';

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->callbackWithToken($oauth, $query['state'], $token)->status);
		}

		/**
		 * Test that an ID token signed with a key that is not in the JWKS is rejected.
		 */
		public function testUnknownKeyIsRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$token = $this->createToken($this->createClaims(['nonce' => $query['nonce']]), ['alg' => 'RS256', 'kid' => 'other']);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->callbackWithToken($oauth, $query['state'], $token)->status);
		}

		/**
		 * Test that a login logs in to the account that a parallel login made for the same new identity.
		 */
		public function testParallelNewIdentityLogsInToSameAccount() {
			$userID = null;
			$oauth = $this->createManager(function (Database $db) use (&$userID) {
				$db->execute('INSERT INTO user_accounts (email, password, flags, registered) VALUES (?, ?, ?, ?)', ['foo@bar.net', '', UserAccountFlags::OAUTH_ACCOUNT, \time()]);
				$userID = (int) $db->getLastInsertID();
				$db->execute('INSERT INTO oauth_accounts (provider, provider_user_id, user_id, linked) VALUES (?, ?, ?, ?)', ['google', 'subject', $userID, \time()]);
			});

			$result = $this->login($oauth, 'google', $this->createClaims());
			$this->assertSame(OAuthStatus::SUCCESS, $result->status);
			$this->assertSame($userID, $result->userID);
			$this->assertFalse($result->registered);
		}

		/**
		 * Test that a login is rejected if a parallel request takes the e-mail address after the check.
		 */
		public function testParallelEmailUseIsRejected() {
			$oauth = $this->createManager(function () {
				$this->users->register('foo@bar.net', new Password('hunter22'), '');
			});

			$this->assertSame(OAuthStatus::EMAIL_IN_USE, $this->login($oauth, 'google', $this->createClaims())->status);
		}

		/**
		 * Test that the value of a state row in the database is not accepted as a state token.
		 */
		public function testStoredStateIsNotStateToken() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$stored = (string) $this->db->getValue('SELECT state FROM oauth_states');
			$_COOKIE[OAuthManager::STATE_COOKIE_NAME] = $stored;
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $query['nonce']]))];

			$this->assertNotSame($query['state'], $stored);
			$this->assertSame(OAuthStatus::INVALID_STATE, $oauth->callback($stored, 'code')->status);
		}

		/**
		 * Test that a cancelled login cannot be completed.
		 */
		public function testCancelledStateIsRejected() {
			$oauth = $this->createManager();
			$query = $this->start($oauth, 'google');
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $query['nonce']]))];
			$oauth->cancel($query['state']);

			$this->assertSame(OAuthStatus::INVALID_STATE, $oauth->callback($query['state'], 'code')->status);
		}

		/**
		 * Test that a cancel with a state that is not in the state cookie does not cancel the login of that state.
		 */
		public function testCancelWithStateOfOtherBrowserKeepsState() {
			$oauth = $this->createManager();
			$victim = $this->start($oauth, 'google');
			$victimCookie = $oauth->stateCookie;
			$this->start($oauth, 'google');
			$oauth->cancel($victim['state']);

			$_COOKIE[OAuthManager::STATE_COOKIE_NAME] = $victimCookie;
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $victim['nonce']]))];
			$this->assertSame(OAuthStatus::SUCCESS, $oauth->callback($victim['state'], 'code')->status);
		}

		/**
		 * Test that an ID token with a subject longer than SUBJECT_MAX_LENGTH is rejected.
		 */
		public function testLongSubjectIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['sub' => \str_repeat('a', OAuthManager::SUBJECT_MAX_LENGTH + 1)]);

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that an e-mail address that is not valid is rejected.
		 */
		public function testInvalidEmailIsRejected() {
			$oauth = $this->createManager();
			$claims = $this->createClaims(['email' => 'foo']);

			$this->assertSame(OAuthStatus::MISSING_EMAIL, $this->login($oauth, 'google', $claims)->status);
		}

		/**
		 * Test that a JWKS key for an algorithm other than RS256 is not used to check an ID token.
		 */
		public function testKeyForOtherAlgorithmIsSkipped() {
			$oauth = $this->createManager();
			$oauth->jwks->keys[0]->alg = 'RS512';

			$this->assertSame(OAuthStatus::INVALID_ID_TOKEN, $this->login($oauth, 'google', $this->createClaims())->status);
		}

		/**
		 * Test that the signing keys are requested one time for many logins.
		 */
		public function testKeysAreCached() {
			$oauth = $this->createManager();
			$this->login($oauth, 'google', $this->createClaims());
			$this->login($oauth, 'google', $this->createClaims());

			$this->assertSame(1, $oauth->keyRequests);
		}

		/**
		 * Complete a login with the given ID token.
		 * @param OAuthManager $oauth OAuth manager.
		 * @param string $state State parameter of the login.
		 * @param string $token ID token.
		 * @return OAuthResult
		 */
		private function callbackWithToken(OAuthManager $oauth, string $state, string $token): OAuthResult {
			$oauth->tokens = (object) ['id_token' => $token];
			return $oauth->callback($state, 'code');
		}

		/**
		 * Start a login, then complete it with an ID token that has the given claims and the nonce of the login.
		 * @param OAuthManager $oauth OAuth manager.
		 * @param string $provider Name of the provider.
		 * @param array<string, mixed> $claims Claims of the ID token.
		 * @return OAuthResult
		 */
		private function login(OAuthManager $oauth, string $provider, array $claims): OAuthResult {
			$query = $this->start($oauth, $provider);
			$oauth->tokens = (object) ['id_token' => $this->createToken($claims + ['nonce' => $query['nonce']]), 'access_token' => 'access'];
			return $oauth->callback($query['state'], 'code');
		}

		/**
		 * Start a link of a Google identity, then complete it with valid claims and the nonce of the link.
		 * @param OAuthManager $oauth OAuth manager.
		 * @param int $userID ID of the account given to getLinkURL().
		 * @param int $sessionUserID ID of the account given to callback().
		 * @return OAuthResult
		 */
		private function link(OAuthManager $oauth, int $userID, int $sessionUserID): OAuthResult {
			\parse_str((string) \parse_url($oauth->getLinkURL('google', $userID), \PHP_URL_QUERY), $query);
			$_COOKIE[OAuthManager::STATE_COOKIE_NAME] = $oauth->stateCookie;
			$oauth->tokens = (object) ['id_token' => $this->createToken($this->createClaims(['nonce' => $query['nonce']]))];
			return $oauth->callback($query['state'], 'code', $sessionUserID);
		}

		/**
		 * Start a login and return the query parameters of the authorization URL.
		 * The state cookie of the login is put in $_COOKIE, as a browser sends it to the callback.
		 * @param OAuthManager $oauth OAuth manager.
		 * @param string $provider Name of the provider.
		 * @return array<string, string>
		 */
		private function start(OAuthManager $oauth, string $provider): array {
			\parse_str((string) \parse_url($oauth->getAuthorizationURL($provider), \PHP_URL_QUERY), $query);
			$_COOKIE[OAuthManager::STATE_COOKIE_NAME] = $oauth->stateCookie;
			return $query;
		}

		/**
		 * Create valid Google ID token claims, with some claims replaced.
		 * @param array<string, mixed> $replace Claims to replace.
		 * @return array<string, mixed>
		 */
		private function createClaims(array $replace = []): array {
			return \array_merge([
				'iss' => 'https://accounts.google.com',
				'aud' => 'client',
				'sub' => 'subject',
				'exp' => \time() + 3600,
				'iat' => \time(),
				'email' => 'Foo@Bar.net',
				'email_verified' => true
			], $replace);
		}

		/**
		 * Encode claims as an ID token signed with the test key.
		 * @param array<string, mixed> $claims Claims of the token.
		 * @param array<string, mixed> $header Header of the token.
		 * @return string
		 */
		private function createToken(array $claims, array $header = ['alg' => 'RS256', 'kid' => 'test']): string {
			$input = self::encode(\json_encode($header)) . '.' . self::encode(\json_encode($claims));
			\openssl_sign($input, $signature, self::getKey(), \OPENSSL_ALGO_SHA256);
			return $input . '.' . self::encode($signature);
		}

		/**
		 * Encode a string as base64url without padding.
		 * @param string $data Data to encode.
		 * @return string
		 */
		private static function encode(string $data): string {
			return \rtrim(\strtr(\base64_encode($data), '+/', '-_'), '=');
		}

		/**
		 * Load the private test key.
		 * @return \OpenSSLAsymmetricKey
		 */
		private static function getKey(): \OpenSSLAsymmetricKey {
			return \openssl_pkey_get_private(\file_get_contents(__DIR__ . '/resources/OAuth/test_key.pem'));
		}

		/**
		 * Create an OAuth manager on a new in-memory database. The manager returns set responses instead of network requests.
		 * The manager keeps the last state cookie in stateCookie instead of sending a header.
		 * The JWKS response contains the public test key with the key ID "test".
		 * @param \Closure|null $race Runs one time before the first transaction, to simulate a parallel request.
		 * @return OAuthManager
		 */
		private function createManager(?\Closure $race = null): OAuthManager {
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
			(new OAuthAccountsTable($db, $meta))->create();
			(new OAuthStatesTable($db, $meta))->create();

			$mailer = new class implements IUserMailer {
				public function sendVerificationCode(int $userID, string $email, string $token, string $code): void {}
				public function sendPasswordReset(int $userID, string $email, string $token): void {}
				public function sendPasswordChanged(int $userID, string $email): void {}
			};
			$this->users = new UserManager($db, $mailer);

			$rsa = \openssl_pkey_get_details(self::getKey())['rsa'];
			$jwks = (object) ['keys' => [(object) ['kty' => 'RSA', 'use' => 'sig', 'kid' => 'test', 'n' => self::encode($rsa['n']), 'e' => self::encode($rsa['e'])]]];

			$google = OAuthProvider::google('client', 'secret');
			$trusted = new OAuthProvider('trusted', 'client', 'secret', $google->authEndpoint, $google->tokenEndpoint, $google->jwksURI, $google->issuers, emailVerifiedClaim: null);
			$providers = [$google, OAuthProvider::microsoft('client', 'secret'), $trusted];
			$oauth = new class($db, 'https://bar.net/callback', $providers) extends OAuthManager {
				public ?\stdClass $tokens = null;
				public ?\stdClass $userInfo = null;
				public ?\stdClass $jwks = null;
				public int $keyRequests = 0;
				public ?string $codeVerifier = null;
				public ?string $stateCookie = null;

				protected function requestTokens(OAuthProvider $provider, string $code, string $redirectURI, string $codeVerifier): ?\stdClass {
					$this->codeVerifier = $codeVerifier;
					return $this->tokens;
				}

				protected function sendStateCookie(string $state, int $expires): void {
					if ($state !== '')
						$this->stateCookie = $state;
				}

				protected function requestUserInfo(string $endpoint, string $accessToken): ?\stdClass {
					return $this->userInfo;
				}

				protected function requestKeys(string $uri): ?\stdClass {
					$this->keyRequests++;
					return $this->jwks;
				}
			};

			$oauth->jwks = $jwks;
			$db->race = $race;
			return $oauth;
		}

		private UserManager $users;
		private Database $db;
	}
