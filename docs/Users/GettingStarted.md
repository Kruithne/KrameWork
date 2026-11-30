## Getting Started with the User System

***Table of Contents***
* **Overview** - Information about the user system.
* **Setup** - Connection, managers and mailer.
* **Tables** - Create and update the tables.
* **Endpoints** - Examples for each part of the user system.
* **Security model** - Security controls of the user system.
* **Application tasks** - Tasks that the application must do.

___
### Overview
The user system gives accounts, logins, sessions, account verification, password reset, permissions and OAuth logins. It has these parts:

class | purpose
--- | ---
[UserManager](UserManager.md) | Register accounts, check logins, verify accounts, change and reset passwords, set flags and permissions.
[UserSessionManager](UserSessionManager.md) | Start, find and end sessions. A cookie identifies the session.
[OAuthManager](OAuthManager.md) | Log in with Google, Microsoft or another OpenID Connect provider.
[UserThrottle](UserThrottle.md) | Count attempts in a time window. `UserManager` uses it to limit failed logins, password changes, registrations and password reset requests.
[IUserMailer](IUserMailer.md) | The application implements this to send verification codes, password reset tokens and password change notifications.
[UserTables](UserTables.md) | The managed tables of the user system.

KrameWork has no router. The examples use one PHP file for each endpoint. Each endpoint includes `bootstrap.php`.

The user tables hold only the columns that the user system uses. Keep application data, such as names, in an application table with a `user_id` column. The examples use a `profiles` table.

___
### Setup
`bootstrap.php` creates the connection and the managers:
```php
<?php
	use KrameWork\Caching\APCu;
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Mailing\SMTPTransport;
	use KrameWork\Users\OAuth\OAuthManager;
	use KrameWork\Users\OAuth\OAuthProvider;
	use KrameWork\Users\UserManager;
	use KrameWork\Users\UserSessionManager;

	require_once(__DIR__ . '/vendor/autoload.php');
	require_once(__DIR__ . '/MyMailer.php');

	const PERMISSION_EDIT_POSTS = 1;

	$db = new Database(new ConnectionString('mysql:host=localhost;dbname=app', 'user', 'password'));

	$users = new UserManager($db, new MyMailer(new SMTPTransport('smtp.bar.net', 465, 'user@bar.net', 'password')));
	$sessions = new UserSessionManager($db, '__Host-session_id', secureCookie: true);
	$oauth = new OAuthManager($db, 'https://bar.net/auth/callback', [
		OAuthProvider::google('google-client-id', 'google-secret'),
		OAuthProvider::microsoft('microsoft-client-id', 'microsoft-secret')
	], new APCu(), secureCookie: true);

	function respond(array $data): never {
		\header('Content-Type: application/json');
		echo \json_encode($data);
		exit;
	}
```

`MyMailer.php` sends the account mails. The application writes the content:
```php
<?php
	use KrameWork\Mailing\IMailTransport;
	use KrameWork\Mailing\Mail;
	use KrameWork\Users\IUserMailer;

	class MyMailer implements IUserMailer
	{
		public function __construct(private IMailTransport $transport) {}

		public function sendVerificationCode(int $userID, string $email, string $token, string $code): void {
			$this->send($email, 'Your verification code', 'Your code is ' . $code . '. Enter it at https://bar.net/verify?token=' . $token);
		}

		public function sendPasswordReset(int $userID, string $email, string $token): void {
			$this->send($email, 'Reset your password', 'Reset your password at https://bar.net/reset?token=' . $token);
		}

		public function sendPasswordChanged(int $userID, string $email): void {
			$this->send($email, 'Your password changed', 'Your password changed. If you did not change it, reset your password at https://bar.net/reset');
		}

		private function send(string $email, string $subject, string $body): void {
			$mail = new Mail();
			$mail->setSender('no-reply@bar.net');
			$mail->to->add($email);
			$mail->setSubject($subject);
			$mail->plainContent->setContent($body);
			$mail->send($this->transport);
		}
	}
```

___
### Tables
`migrate.php` creates and updates the tables. Run it one time for each deploy. `ProfilesTable` is an application table.
```php
<?php
	use KrameWork\Database\Schema\DatabaseManager;
	use KrameWork\Database\Schema\MySQLManagedTable;
	use KrameWork\Database\Schema\MySQLMetaTable;
	use KrameWork\Database\Schema\TableVersion;
	use KrameWork\Users\Schema\DatabaseType;
	use KrameWork\Users\Schema\OAuthAccountsTable;
	use KrameWork\Users\Schema\OAuthStatesTable;
	use KrameWork\Users\Schema\UserAccountsTable;
	use KrameWork\Users\Schema\UserPermissionsTable;
	use KrameWork\Users\Schema\UserResetTokensTable;
	use KrameWork\Users\Schema\UserSessionsTable;
	use KrameWork\Users\Schema\UserThrottlesTable;
	use KrameWork\Users\Schema\UserVerificationCodesTable;

	require_once(__DIR__ . '/bootstrap.php');

	class ProfilesTable extends MySQLManagedTable
	{
		public function getName(): string {
			return 'profiles';
		}

		public function versionLog(): array {
			return [new TableVersion(1, ['CREATE TABLE profiles (user_id BIGINT NOT NULL PRIMARY KEY, first_name VARCHAR(50) NOT NULL, last_name VARCHAR(50) NOT NULL)'])];
		}
	}

	$meta = new MySQLMetaTable($db);
	$manager = new DatabaseManager();
	$manager->userAccounts = new UserAccountsTable($db, $meta, DatabaseType::MYSQL);
	$manager->userSessions = new UserSessionsTable($db, $meta);
	$manager->userVerificationCodes = new UserVerificationCodesTable($db, $meta);
	$manager->userResetTokens = new UserResetTokensTable($db, $meta);
	$manager->userPermissions = new UserPermissionsTable($db, $meta);
	$manager->oauthAccounts = new OAuthAccountsTable($db, $meta);
	$manager->oauthStates = new OAuthStatesTable($db, $meta);
	$manager->userThrottles = new UserThrottlesTable($db, $meta);
	$manager->profiles = new ProfilesTable($db, $meta);

	print_r($manager->updateSchema());
```

___
### Endpoints
#### Register
`register()` checks the e-mail address and the password, creates an account that requires verification, and sends a code. Write the application data after `register()`.

`EMAIL_IN_USE` shows that an account uses the e-mail address. If the application must not show which e-mail addresses have accounts, give the same response for `EMAIL_IN_USE` and `SUCCESS`, for example "Check your e-mail".
```php
<?php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Security\Password;
	use KrameWork\Users\RegisterStatus;

	require_once(__DIR__ . '/bootstrap.php');

	[$email, $password, $firstName, $lastName] = HTTPContext::getFormDataValues('email', 'password', 'first_name', 'last_name');
	$result = $users->register((string) $email, new Password((string) $password), HTTPContext::getRemoteAddress());

	switch ($result->status) {
		case RegisterStatus::SUCCESS:
			$db->execute('INSERT INTO profiles (user_id, first_name, last_name) VALUES (?, ?, ?)', [$result->userID, (string) $firstName, (string) $lastName]);
			respond(['verify' => $users->getVerificationToken($result->userID)]);

		case RegisterStatus::INVALID_EMAIL:
			respond(['error' => 'Invalid e-mail address']);

		case RegisterStatus::INVALID_PASSWORD:
			respond(['error' => 'Password must have at least 8 characters']);

		case RegisterStatus::EMAIL_IN_USE:
			respond(['error' => 'E-mail address in use']);

		case RegisterStatus::THROTTLED:
			respond(['error' => 'Too many attempts. Try again later.']);
	}
```

#### Verify
A correct code verifies the account and logs the user in.
```php
<?php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Users\VerificationStatus;

	require_once(__DIR__ . '/bootstrap.php');

	[$token, $code] = HTTPContext::getFormDataValues('token', 'code');
	$result = $users->checkVerificationCode((string) $token, (string) $code);

	if ($result->status === VerificationStatus::TOO_MANY_ATTEMPTS)
		respond(['error' => 'Too many attempts. Try again later.']);

	if ($result->status === VerificationStatus::CODE_EXPIRED)
		respond(['error' => 'The code has expired. Log in to get a new code.']);

	if ($result->status !== VerificationStatus::SUCCESS)
		respond(['error' => 'Invalid code']);

	$sessions->start($result->userID);
	respond(['success' => true]);
```

#### Log in
`verifyLogin()` does not start a session. Start the session for `SUCCESS` only. An account that is not verified gets a new code if it has no open verification, or if the verification has expired.

`verifyLogin()` limits failed logins for each e-mail address and each client address. Behind a reverse proxy, give the address of the client, not the address of the proxy. See `HTTPContext::getRemoteAddress()` in [HTTPContext](../HTTP/HTTPContext.md).
```php
<?php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Security\Password;
	use KrameWork\Users\LoginStatus;

	require_once(__DIR__ . '/bootstrap.php');

	[$email, $password] = HTTPContext::getFormDataValues('email', 'password');
	$result = $users->verifyLogin((string) $email, new Password((string) $password), HTTPContext::getRemoteAddress());

	switch ($result->status) {
		case LoginStatus::SUCCESS:
			$sessions->start($result->userID);
			respond(['success' => true]);

		case LoginStatus::REQUIRES_VERIFICATION:
			$token = $users->createVerification($result->userID);
			respond(['verify' => $token]);

		case LoginStatus::REQUIRES_PASSWORD_RESET:
			$users->requestPasswordResetByID($result->userID);
			respond(['error' => 'Reset your password. We sent you a link.']);

		case LoginStatus::ACCOUNT_DISABLED:
			respond(['error' => 'This account is disabled']);

		case LoginStatus::THROTTLED:
			respond(['error' => 'Too many attempts. Try again later.']);

		default:
			respond(['error' => 'Incorrect e-mail address or password']);
	}
```

#### Log out
```php
<?php
	require_once(__DIR__ . '/bootstrap.php');

	$sessions->endCurrent();
	respond(['success' => true]);
```

#### Reset a password
The request endpoint gives the same response for each status. Do not show `NO_ACCOUNT`, `THROTTLED` or `OAUTH_ACCOUNT` to the user, because these show which e-mail addresses have accounts.

The mailer sends the token only for an account that exists. If the mailer sends during the request, the response time shows which e-mail addresses have accounts. To prevent this, put the mail in a queue, or send the response before the mail.
```php
<?php
	// reset-request.php
	use KrameWork\HTTP\HTTPContext;

	require_once(__DIR__ . '/bootstrap.php');

	$users->requestPasswordReset((string) HTTPContext::getFormDataValue('email'), HTTPContext::getRemoteAddress());
	respond(['success' => true]);
```

A password outside the password policy gives `INVALID_PASSWORD`, and the token stays valid.
```php
<?php
	// reset-apply.php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Security\Password;
	use KrameWork\Users\PasswordResetStatus;

	require_once(__DIR__ . '/bootstrap.php');

	[$token, $password] = HTTPContext::getFormDataValues('token', 'password');
	$result = $users->applyPasswordReset((string) $token, new Password((string) $password));

	if ($result->status === PasswordResetStatus::INVALID_PASSWORD)
		respond(['error' => 'Password must have at least 8 characters']);

	if ($result->status !== PasswordResetStatus::SUCCESS)
		respond(['error' => 'Invalid or expired link']);

	respond(['success' => true]);
```

#### Change a password
`changePassword()` deletes all sessions of the account, also the current session. Start a new session after `SUCCESS`, so the user stays logged in.
```php
<?php
	// change-password.php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Security\Password;
	use KrameWork\Users\PasswordChangeStatus;

	require_once(__DIR__ . '/bootstrap.php');

	$session = $sessions->getCurrent();
	if ($session === null) {
		\http_response_code(401);
		respond(['error' => 'Not logged in']);
	}

	[$current, $new] = HTTPContext::getFormDataValues('current_password', 'new_password');
	$status = $users->changePassword($session->userID, new Password((string) $current), new Password((string) $new));

	switch ($status) {
		case PasswordChangeStatus::SUCCESS:
			$sessions->start($session->userID);
			respond(['success' => true]);

		case PasswordChangeStatus::INVALID_PASSWORD:
			respond(['error' => 'Incorrect current password']);

		case PasswordChangeStatus::INVALID_NEW_PASSWORD:
			respond(['error' => 'Password must have at least 8 characters']);

		case PasswordChangeStatus::THROTTLED:
			respond(['error' => 'Too many attempts. Try again later.']);

		default:
			respond(['error' => 'This account has no password']);
	}
```

#### Log in with OAuth
Send the user to the authorization URL of the provider:
```php
<?php
	// oauth-start.php?provider=google
	use KrameWork\HTTP\HTTPContext;

	require_once(__DIR__ . '/bootstrap.php');

	$url = $oauth->getAuthorizationURL((string) HTTPContext::getQueryDataValue('provider'));
	\header('Location: ' . ($url ?? '/login?error=unknown_provider'));
```

The provider sends the user back to the callback URL. For a new account, `registered` is true. The example fills the profile from the claims of the ID token. If the user cancels the login, the provider sends an `error` parameter in place of a code. Give the state to `cancel()`.
```php
<?php
	// auth/callback.php
	use KrameWork\HTTP\HTTPContext;
	use KrameWork\Users\OAuth\OAuthStatus;

	require_once(__DIR__ . '/../bootstrap.php');

	[$state, $code, $error] = HTTPContext::getQueryDataValues('state', 'code', 'error');
	if (\is_string($error)) {
		if (\is_string($state))
			$oauth->cancel($state);

		\header('Location: /login?error=oauth_cancelled');
		exit;
	}

	if (!\is_string($state) || !\is_string($code)) {
		\header('Location: /login?error=oauth');
		exit;
	}

	$result = $oauth->callback($state, $code);
	if ($result->status !== OAuthStatus::SUCCESS) {
		\header('Location: /login?error=' . \strtolower($result->status->name));
		exit;
	}

	if ($result->registered)
		$db->execute('INSERT INTO profiles (user_id, first_name, last_name) VALUES (?, ?, ?)', [
			$result->userID,
			(string) ($result->claims->given_name ?? ''),
			(string) ($result->claims->family_name ?? '')
		]);

	$sessions->start($result->userID);
	\header('Location: /');
```

#### Require a session
`getCurrent()` returns null for a disabled account.
```php
<?php
	// me.php
	require_once(__DIR__ . '/bootstrap.php');

	$session = $sessions->getCurrent();
	if ($session === null) {
		\http_response_code(401);
		respond(['error' => 'Not logged in']);
	}

	respond(['profile' => $db->getRow('SELECT first_name, last_name FROM profiles WHERE user_id = ?', [$session->userID])]);
```

#### Protect against CSRF
The session cookie is `SameSite=Lax`. Also check a CSRF token in each endpoint that changes state. The page gets the token from the session:
```php
<?php
	// csrf.php
	require_once(__DIR__ . '/bootstrap.php');

	$session = $sessions->getCurrent();
	if ($session === null) {
		\http_response_code(401);
		respond(['error' => 'Not logged in']);
	}

	respond(['csrf' => $session->getCSRFToken()]);
```

The page sends the token with each request that changes state. The endpoint checks it:
```php
<?php
	// update-profile.php
	use KrameWork\HTTP\HTTPContext;

	require_once(__DIR__ . '/bootstrap.php');

	$session = $sessions->getCurrent();
	if ($session === null || !$session->checkCSRFToken((string) HTTPContext::getFormDataValue('csrf'))) {
		\http_response_code(403);
		respond(['error' => 'Not allowed']);
	}

	[$firstName, $lastName] = HTTPContext::getFormDataValues('first_name', 'last_name');
	$db->execute('UPDATE profiles SET first_name = ?, last_name = ? WHERE user_id = ?', [(string) $firstName, (string) $lastName, $session->userID]);
	respond(['success' => true]);
```

A new session has a new token. After `start()`, get the token again.

#### Require a permission
The application defines the permission values. A disabled account has no permissions.
```php
<?php
	// edit-post.php
	require_once(__DIR__ . '/bootstrap.php');

	$session = $sessions->getCurrent();
	if ($session === null || !$users->hasPermission($session->userID, PERMISSION_EDIT_POSTS)) {
		\http_response_code(403);
		respond(['error' => 'Not allowed']);
	}
```

#### Manage accounts
Use these calls in an admin tool:
```php
$users->setPermission($userID, PERMISSION_EDIT_POSTS, true);
$users->setFlag($adminID, UserAccountFlags::ALL_PERMISSIONS, true);

$users->setFlag($userID, UserAccountFlags::ACCOUNT_DISABLED, true);
$sessions->endAll($userID);
```

___
### Security model
The user system implements these controls. All times are in seconds.

control | behaviour | implemented by
--- | --- | ---
Password hashing | New hashes use Argon2id with the default cost of PHP. If PHP has no Argon2id support, new hashes use bcrypt. | `UserManager::register()`, `applyPasswordReset()`, `changePassword()`
Password rehash | After a correct password, a hash of an old algorithm or cost is replaced with a new hash. | `UserManager::verifyLogin()`, `Password::needsRehash()`
Password policy | At least `PASSWORD_MIN_LENGTH` (8) characters. Each Unicode character counts as one. At most `PASSWORD_MAX_LENGTH` (1024) bytes. With bcrypt, at most 72 bytes and no NUL byte. The password must be valid UTF-8. A password is not truncated. The policy applies to `register()`, `applyPasswordReset()` and the new password of `changePassword()`. | `UserManager::isValidPassword()`
Login throttle | More than `LOGIN_MAX_ATTEMPTS` (5) attempts for an e-mail address, or more than `LOGIN_ADDRESS_MAX_ATTEMPTS` (20) attempts for a client address, in `LOGIN_ATTEMPT_WINDOW` (900) give `THROTTLED`. A `THROTTLED` attempt does no password check. A correct password clears the count of the e-mail address and removes the attempt from the count of the client address. | `UserManager::verifyLogin()`
Password change throttle | More than `LOGIN_MAX_ATTEMPTS` (5) checks of the current password for a user ID in `LOGIN_ATTEMPT_WINDOW` (900) give `THROTTLED`. | `UserManager::changePassword()`
Registration throttle | More than `REGISTER_MAX_ATTEMPTS` (5) registrations for a client address in `REGISTER_ATTEMPT_WINDOW` (3600) give `THROTTLED`. | `UserManager::register()`
Password reset request throttle | More than `RESET_ADDRESS_MAX_ATTEMPTS` (5) requests for a client address in `RESET_ATTEMPT_WINDOW` (3600) give `THROTTLED`. An account gets at most one token in `RESET_SEND_INTERVAL` (300). | `UserManager::requestPasswordReset()`, `requestPasswordResetByID()`
Throttle counters | The counters store a SHA-256 hash of the action and the subject. The count is correct for parallel requests. | `UserThrottle`
Account enumeration: timing | Each login attempt that is not throttled, and that has a password that can be hashed, does one password hash operation. If no account has the e-mail address, or the account is an OAuth account, `verifyLogin()` hashes the password and discards the hash. | `UserManager::verifyLogin()`
Account enumeration: statuses | An OAuth account gives `INVALID_PASSWORD` at login. `ACCOUNT_DISABLED`, `REQUIRES_PASSWORD_RESET` and `REQUIRES_VERIFICATION` occur only after a correct password. `THROTTLED` and a password that cannot be hashed give the same status for each e-mail address. | `UserManager::verifyLogin()`
Verification codes | A code has 8 random digits. A verification expires `VERIFY_LIFETIME` (3600) after it is created. A code can be used one time. After `VERIFY_MAX_ATTEMPTS` (5) incorrect codes, the verification is locked until it expires. A new code does not reset the attempt count. A code is sent at most one time in `VERIFY_SEND_INTERVAL` (300), unless forced. The verification token has 16 random bytes. The table stores a SHA-256 hash of the code and of the token. | `UserManager::createVerification()`, `checkVerificationCode()`, `sendVerificationCode()`, `getVerificationToken()`
Password reset tokens | A token has 16 random bytes (128 bits). A token is valid for `RESET_LIFETIME` (3600) and can be used one time. A new token replaces the old token of the account. The table stores a SHA-256 hash of the token. A password outside the policy does not use the token. A password change deletes the token. | `UserManager::requestPasswordReset()`, `requestPasswordResetByID()`, `applyPasswordReset()`, `changePassword()`
Session IDs | A session ID has 32 random bytes (256 bits). The table stores a SHA-256 hash of the session ID. | `UserSessionManager::create()`
Session rotation at login | `start()` creates a new session ID and ends the session of the current request. | `UserSessionManager::start()`
Session timeout | A session expires `$lifetime` (default 2592000) after its creation, or `$idleTimeout` (default 604800) after its last activity. An expired session is deleted and not returned. The last activity is written at most one time in `ACTIVITY_INTERVAL` (60). | `UserSessionManager::get()`, `create()`, `purgeExpired()`
Session cookie | The cookie is `HttpOnly` and `SameSite=Lax`, with the path `/`. It is `Secure` if `$secureCookie` is true, or if `$secureCookie` is null and the request uses HTTPS. The cookie expires `$lifetime` after `start()`. | `UserSessionManager::start()`, `endCurrent()`
Disabled accounts | An account with the `ACCOUNT_DISABLED` flag gets no session from `get()`, has no permissions, and cannot log in with a password or with OAuth. | `UserSessionManager::get()`, `UserManager::hasPermission()`, `verifyLogin()`, `OAuthManager::callback()`
Session invalidation | A password change and a password reset delete all sessions of the account in the same transaction as the new hash. Both send a notification with `IUserMailer::sendPasswordChanged()`. A password reset also clears the login count of the e-mail address. | `UserManager::changePassword()`, `applyPasswordReset()`
CSRF token | The token is an HMAC-SHA256 of the session ID. The check compares in constant time. A new session has a new token. | `UserSession::getCSRFToken()`, `checkCSRFToken()`
OAuth code flow | Logins use the authorization code flow (`response_type=code`). | `OAuthManager::getAuthorizationURL()`, `getLinkURL()`, `callback()`
OAuth PKCE | Each login has a code verifier of 32 random bytes and sends a `S256` code challenge. The token request sends the code verifier. | `OAuthManager::getAuthorizationURL()`, `getLinkURL()`, `callback()`
OAuth state | A state token has 32 random bytes. It is valid for `STATE_LIFETIME` (600) and can be used one time. The table stores a SHA-256 hash of the state token. The state must match the `oauth_state` cookie of the browser. This cookie is `HttpOnly` and `SameSite=Lax`, with the path `/`. It is `Secure` if `$secureCookie` is true, or if `$secureCookie` is null and the request uses HTTPS. `callback()` and `cancel()` delete the cookie. The state of a link holds the user ID, and the callback must give the same user ID. | `OAuthManager::getAuthorizationURL()`, `getLinkURL()`, `callback()`, `cancel()`
OAuth nonce | The nonce is an HMAC-SHA256 of the state token. The `nonce` claim of the ID token must match it. | `OAuthManager::callback()`
ID token signature | The ID token must have the `RS256` algorithm and a key ID. The signature must verify with the RSA key of that key ID in the JWKS of the provider. JWKS keys with a `use` other than `sig` or an `alg` other than `RS256` are not used. | `OAuthManager::callback()`
ID token issuer | The `iss` claim must be equal to an issuer of the provider. An issuer with `{tenantid}` matches only if the `tid` claim is a GUID. | `OAuthManager::callback()`, `OAuthProvider`
ID token audience | The `aud` claim must contain the client ID. If `aud` has more than one value, the `azp` claim must be the client ID. | `OAuthManager::callback()`
ID token time | `exp` and `iat` must be present and valid. `nbf` must be valid if present. The time claims can differ from the server clock by `CLOCK_SKEW` (60). | `OAuthManager::callback()`
ID token subject | The `sub` claim must not be empty and can have at most `SUBJECT_MAX_LENGTH` (255) characters. | `OAuthManager::callback()`
Verified e-mail address | An OAuth login needs a valid e-mail address with at most `EMAIL_MAX_LENGTH` (254) characters. The `emailVerifiedClaim` of the provider must be true. Claims from the UserInfo endpoint are used only if their `sub` claim is equal to the `sub` claim of the ID token. | `OAuthManager::callback()`, `OAuthProvider`
Account link | A new identity with an e-mail address that an account uses gives `EMAIL_IN_USE`. An identity is linked to an existing account only through `getLinkURL()` and `callback()` with the same user ID. An identity can be linked to one account only. `unlink()` does not remove the last identity of an `OAUTH_ACCOUNT` account. | `OAuthManager::callback()`, `getLinkURL()`, `unlink()`
JWKS cache | The signing keys are kept for `KEYS_LIFETIME` (3600), in memory and in the `IDataCache` if one is given. A token with an unknown key ID gets the keys again, at most one time in `KEYS_REFETCH_COOLDOWN` (300). If a request for the keys fails, the old keys stay in use. Requests to the provider time out after `REQUEST_TIMEOUT` (10). | `OAuthManager::callback()`

___
### Application tasks
The user system does not do these tasks. The application must do them:
* Limit the rate of requests to the verify endpoint. `UserManager` limits failed logins, registrations, password reset requests, password changes and the mails it sends. To limit other endpoints, use [UserThrottle](UserThrottle.md).
* Behind a reverse proxy, give the address of the client to `verifyLogin()`, `register()` and `requestPasswordReset()`, not the address of the proxy.
* `UserManager` checks the e-mail address and the password policy. Check other input, such as profile data, before the application stores it.
* If the application must not show which e-mail addresses have accounts, give the same response for `EMAIL_IN_USE` and `SUCCESS` of `register()`.
* Call `UserSessionManager::start()` and `endCurrent()` before output starts, because they set a cookie.
* Check the CSRF token in each endpoint that changes state. See **Protect against CSRF**.
