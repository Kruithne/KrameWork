## KrameWork\Users\UserManager

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`UserManager` registers and deletes user accounts, checks logins, verifies accounts, changes and resets passwords and checks permissions.

`UserManager` uses a `Database` connection that contains the user tables. See [UserTables](UserTables.md). The SQL works on MySQL, PostgreSQL, SQLite and SQL Server.

`UserManager` does not send mail itself. It gives verification codes, password reset tokens and password change notifications to an [IUserMailer](IUserMailer.md) that the application supplies.

`UserManager` does not start sessions. Use [UserSessionManager](UserSessionManager.md) to start a session after a successful login.

`verifyLogin()`, `register()`, `requestPasswordReset()` and `changePassword()` limit attempts with a [UserThrottle](UserThrottle.md). `UserManager` does not limit the rate of other requests. Limit the rate of the verify endpoint in the application.

User IDs are auto-increment integers. E-mail addresses are trimmed and changed to lower case.

`register()` checks the e-mail address and the password. `applyPasswordReset()` and `changePassword()` check the new password. See [Input checks](#input-checks). The application does not have to do these checks itself.
___
### Examples
Register an account:
```php
$users = new UserManager($db, new MyMailer($transport));

$result = $users->register($email, new Password($password), HTTPContext::getRemoteAddress());
if ($result->status === RegisterStatus::SUCCESS)
	$token = $users->getVerificationToken($result->userID);
```

Log in:
```php
$result = $users->verifyLogin($email, new Password($password), HTTPContext::getRemoteAddress());

if ($result->status === LoginStatus::SUCCESS)
	$sessions->start($result->userID);

if ($result->status === LoginStatus::REQUIRES_VERIFICATION)
	$token = $users->createVerification($result->userID);
```

Verify an account and log in:
```php
$result = $users->checkVerificationCode($token, $code);

if ($result->status === VerificationStatus::SUCCESS)
	$sessions->start($result->userID);
```

Reset a password:
```php
$users->requestPasswordReset($email, HTTPContext::getRemoteAddress());

// later, with the token from the mail
$result = $users->applyPasswordReset($token, new Password($newPassword));
```

Change a password:
```php
$status = $users->changePassword($session->userID, new Password($currentPassword), new Password($newPassword));

if ($status === PasswordChangeStatus::SUCCESS)
	$sessions->start($session->userID);
```

Check a permission:
```php
const PERMISSION_EDIT_POSTS = 1;

$users->setPermission($userID, PERMISSION_EDIT_POSTS, true);
$users->hasPermission($userID, PERMISSION_EDIT_POSTS); // true
```

Delete an account:
```php
deleteProfile($userID);
$users->deleteAccount($userID);
```

### Application data
The user tables hold only the columns that the user system uses. Keep application data, such as names, in an application table with a `user_id` column. Add a revision file for that table to the application track. See [SchemaManager](../Database/SchemaManager.md).

`deleteAccount()` deletes the rows of the account in all user tables, including `user_sessions`, `oauth_accounts` and `oauth_states`. Create all the user tables to use it. It does not delete application data. Delete that data first.

### Input checks
`register()` checks the e-mail address after it is trimmed and changed to lower case. The address must pass `FILTER_VALIDATE_EMAIL` and have at most 254 characters.

The password policy applies to `register()`, `applyPasswordReset()` and the new password of `changePassword()`. Call `isValidPassword()` to check a password before the call.
* The password must have at least `PASSWORD_MIN_LENGTH` (8) characters. Each Unicode character counts as one.
* The password must have at most `PASSWORD_MAX_LENGTH` (1024) bytes. If PHP has no Argon2id support, the maximum is 72 bytes, because bcrypt ignores the bytes after 72.
* If PHP has no Argon2id support, the password must not contain a NUL byte, because bcrypt cannot hash it.
* A password is not truncated. A password that is not valid UTF-8 is rejected.

### Password hashes
New password hashes use Argon2id with the default cost parameters of PHP. If PHP has no Argon2id support, they use bcrypt. Old bcrypt hashes still verify.

After a correct password, `verifyLogin()` checks the stored hash with `Password::needsRehash()`. If the hash uses an old algorithm or cost, `verifyLogin()` stores a new hash. This also occurs when the result is `ACCOUNT_DISABLED`, `REQUIRES_PASSWORD_RESET` or `REQUIRES_VERIFICATION`.

### Password change
`changePassword()` changes the password of a logged in user. The user must give the current password. The checks run in this order: account, OAuth account, new password policy, throttle, current password.

Each check of the current password counts for the user ID. More than `LOGIN_MAX_ATTEMPTS` (5) checks in `LOGIN_ATTEMPT_WINDOW` (900) seconds give `THROTTLED`. A `THROTTLED` attempt does no password check. A success clears the counter.

A success does these steps in one transaction:
* Store the new hash.
* Remove the `FORCE_PASSWORD_RESET` flag.
* Delete the password reset token of the account.
* Delete all sessions of the account, also the session of the current request.

After the transaction, `changePassword()` sends a notification with `IUserMailer::sendPasswordChanged()`. Call `UserSessionManager::start()` after `SUCCESS` to give the current client a new session.

### Password change status
status | description
--- | ---
`SUCCESS` | The password was changed. All sessions of the account were deleted.
`NO_ACCOUNT` | No account has the ID.
`OAUTH_ACCOUNT` | The account is an OAuth account and has no password.
`INVALID_PASSWORD` | The current password is incorrect, or cannot be hashed. Nothing was changed.
`INVALID_NEW_PASSWORD` | The new password is outside the password policy. See [Input checks](#input-checks). The attempt was not counted.
`THROTTLED` | The user ID has too many checks of the current password. The password was not checked.

### Verification
A new account has the `REQUIRES_VERIFICATION` flag. `register()` sends an eight-digit code and a verification token to the mailer. A correct code removes the flag. A successful password reset also removes the flag, because the reset token was sent to the e-mail address.

A verification expires `VERIFY_LIFETIME` (3600) seconds after it is created. After `VERIFY_MAX_ATTEMPTS` (5) incorrect codes, the verification is locked until it expires. A new code does not reset the attempt count.

Call `createVerification()` to get a token for the verification. It sends a new code only if the account has no open verification, or the verification has expired. Only call it for a user that gave the correct password, for example after `verifyLogin()` returns `REQUIRES_VERIFICATION`.

### Login throttle
`verifyLogin()` counts each attempt for the e-mail address and for the client address. The counters use a window of `LOGIN_ATTEMPT_WINDOW` (900) seconds. The window starts with the first attempt.

* More than `LOGIN_MAX_ATTEMPTS` (5) attempts for one e-mail address give `THROTTLED`. This applies to all e-mail addresses, also when no account exists.
* More than `LOGIN_ADDRESS_MAX_ATTEMPTS` (20) attempts from one client address give `THROTTLED`.
* A `THROTTLED` attempt does no password check, also when the password is correct.
* A password that is too long, or that contains a NUL byte with bcrypt, gives `INVALID_PASSWORD` with no password check and no account lookup. The result is the same for each e-mail address. The attempt stays counted. The minimum length does not apply at login.
* A correct password clears the counter of the e-mail address and removes the attempt from the counter of the client address. Thus only failed attempts stay counted.
* A successful `applyPasswordReset()` clears the counter of the e-mail address of the account.
* An empty client address skips the client address limit. The e-mail address limit always applies.

### Registration and password reset throttle
`register()` and `requestPasswordReset()` count each attempt for the client address. An empty client address skips the limit.
* More than `REGISTER_MAX_ATTEMPTS` (5) registrations in `REGISTER_ATTEMPT_WINDOW` (3600) seconds give `THROTTLED`. Rejected registrations also count.
* More than `RESET_ADDRESS_MAX_ATTEMPTS` (5) password reset requests in `RESET_ATTEMPT_WINDOW` (3600) seconds give `THROTTLED`. Requests for e-mail addresses with no account also count.
* A `THROTTLED` attempt sends no mail.

The throttles use the `user_throttles` table. See [UserTables](UserTables.md).

> **Note**: Behind a reverse proxy, give the address of the client, not the address of the proxy. Otherwise all users share one counter. See `HTTPContext::getRemoteAddress()` in [HTTPContext](../HTTP/HTTPContext.md).

### Login status
status | description
--- | ---
`SUCCESS` | The password is correct. `userID` is set.
`NO_ACCOUNT` | No account has the e-mail address. Do not show this to the user. Show the same message as for `INVALID_PASSWORD`.
`INVALID_PASSWORD` | The password is incorrect, the password cannot be hashed (see [Login throttle](#login-throttle)), or the account is an OAuth account.
`ACCOUNT_DISABLED` | The password is correct, but the account has the `ACCOUNT_DISABLED` flag.
`REQUIRES_PASSWORD_RESET` | The password is correct, but the account has the `FORCE_PASSWORD_RESET` flag. `userID` is set.
`REQUIRES_VERIFICATION` | The password is correct, but the account is not verified. `userID` is set.
`THROTTLED` | The e-mail address or the client address has too many attempts. The password was not checked. Show a message such as "Too many attempts. Try again later." This status does not show if an account exists.

### Register status
status | description
--- | ---
`SUCCESS` | The account was created and the verification code was sent. `userID` is set.
`INVALID_EMAIL` | The e-mail address is malformed or has more than 254 characters.
`INVALID_PASSWORD` | The password is outside the password policy. See [Input checks](#input-checks).
`EMAIL_IN_USE` | An account uses the e-mail address. No mail was sent.
`THROTTLED` | The client address has too many registrations. No mail was sent.

> **Note**: `EMAIL_IN_USE` shows that an account uses the e-mail address. If the application must not show which e-mail addresses have accounts, give the same response for `EMAIL_IN_USE` and `SUCCESS`.

### Password reset status
status | description
--- | ---
`SUCCESS` | The token was sent, or the password was changed.
`NO_ACCOUNT` | No account has the e-mail address or ID. Do not show this to users that are not logged in.
`THROTTLED` | A token was sent less than `RESET_SEND_INTERVAL` (300) seconds ago, or the client address has too many requests. Do not show this to users that are not logged in.
`OAUTH_ACCOUNT` | The account is an OAuth account and has no password. Do not show this to users that are not logged in.
`INVALID_TOKEN` | The token does not exist or was used.
`TOKEN_EXPIRED` | The token is older than `RESET_LIFETIME` (3600) seconds.
`INVALID_PASSWORD` | The new password is outside the password policy. The token was not used and stays valid.

> **Note**: A successful password reset deletes all sessions of the account and sends a notification with `IUserMailer::sendPasswordChanged()`.
___
### Functions
##### > __construct() : `void`
UserManager constructor.

parameter | type | description
--- | --- | ---
`$db` | `Generic` | Database that contains the user tables.
`$mailer` | `IUserMailer` | Sends verification codes, password reset tokens and password change notifications.
##### > register() : `RegisterResult`
Register a user account that requires verification, and send the verification code. The checks run in this order: throttle, e-mail address, password, insert. The result has a `status` (`RegisterStatus`) and a `userID`. `userID` is set only for `SUCCESS`. See [Register status](#register-status).

parameter | type | description
--- | --- | ---
`$email` | `string` | E-mail address of the account.
`$password` | `Password` | Password of the account.
`$clientAddress` | `string` | Address of the client, for example `HTTPContext::getRemoteAddress()`. An empty string skips the limit.
##### > isValidPassword() : `bool`
Check a password against the password policy. Returns false if the password is outside the policy or is not valid UTF-8. See [Input checks](#input-checks).

parameter | type | description
--- | --- | ---
`$password` | `Password` | Password to check.
##### > createVerification() : `string`
Get a verification token for an account. If the account has an open verification, this gives a new token for it and sends no code. Otherwise, this creates a new verification and sends the code. Returns the verification token.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.

exception | reason
--- | ---
`UnknownUserException` | No account has the ID.
##### > emailInUse() : `bool`
Check if an account uses an e-mail address.

parameter | type | description
--- | --- | ---
`$email` | `string` | E-mail address to check.
##### > verifyLogin() : `LoginResult`
Check the e-mail address and password of a login attempt. This does not start a session. Each attempt that is not throttled does one password hash operation, so the response time does not show if an account exists. A password that cannot be hashed gives `INVALID_PASSWORD` with no hash operation. A correct password with a hash of an old algorithm or cost gets a new hash. See [Password hashes](#password-hashes). The result has a `status` (`LoginStatus`) and a `userID`. See [Login throttle](#login-throttle).

parameter | type | description
--- | --- | ---
`$email` | `string` | E-mail address of the account.
`$password` | `Password` | Password given for the account.
`$clientAddress` | `string` | Address of the client, for example `HTTPContext::getRemoteAddress()`. An empty string skips the client address limit.
##### > getVerificationToken() : `string|null`
Get a new verification token for the open verification of an account. The old token stops working. The code and the attempt count do not change. Returns null if the account has no open verification, or if the verification has expired.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
##### > checkVerificationCode() : `VerificationResult`
Check a verification code. A code can be used one time. The result has a `status` (`VerificationStatus`: `SUCCESS`, `INVALID_CODE`, `TOO_MANY_ATTEMPTS` or `CODE_EXPIRED`) and a `userID`.

parameter | type | description
--- | --- | ---
`$token` | `string` | Verification token.
`$code` | `string` | Verification code given by the user.
##### > sendVerificationCode() : `SendCodeStatus`
Send a new verification code. The old code stops working. The code is sent at most one time in `VERIFY_SEND_INTERVAL` (300) seconds, unless forced. Returns `SUCCESS`, `INVALID_TOKEN` or `THROTTLED`. Returns `INVALID_TOKEN` if the verification has expired or is locked.

parameter | type | description
--- | --- | ---
`$token` | `string` | Verification token.
`$force` | `bool` | Send the code even if it was sent recently. **Default: false**.
##### > requestPasswordReset() : `PasswordResetStatus`
Send a password reset token to the account with an e-mail address. Each request counts for the client address. See [Registration and password reset throttle](#registration-and-password-reset-throttle). To keep e-mail addresses private, give the user the same response for each status. The mailer runs only for an account that exists. See [Getting Started](GettingStarted.md#reset-a-password).

parameter | type | description
--- | --- | ---
`$email` | `string` | E-mail address of the account.
`$clientAddress` | `string` | Address of the client, for example `HTTPContext::getRemoteAddress()`. An empty string skips the limit.
##### > requestPasswordResetByID() : `PasswordResetStatus`
Send a password reset token to the account with an ID. A token is sent at most one time in `RESET_SEND_INTERVAL` (300) seconds for each account.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
##### > applyPasswordReset() : `PasswordResetResult`
Set a new password with a password reset token. This removes the `FORCE_PASSWORD_RESET` and `REQUIRES_VERIFICATION` flags, deletes the open verification and all sessions of the account, and clears the login counter of the e-mail address of the account. After the transaction, it sends a notification with `IUserMailer::sendPasswordChanged()`. A token can be used one time. A password outside the password policy gives `INVALID_PASSWORD` and does not use the token. The result has a `status` (`PasswordResetStatus`: `SUCCESS`, `INVALID_PASSWORD`, `INVALID_TOKEN` or `TOKEN_EXPIRED`) and a `userID`. `userID` is set only for `SUCCESS`.

parameter | type | description
--- | --- | ---
`$token` | `string` | Password reset token.
`$password` | `Password` | New password.
##### > changePassword() : `PasswordChangeStatus`
Change the password of an account with the current password. A success removes the `FORCE_PASSWORD_RESET` flag, deletes the password reset token and all sessions of the account, and sends a notification. Start a new session for the current client after `SUCCESS`. See [Password change](#password-change).

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
`$current` | `Password` | Current password of the account.
`$new` | `Password` | New password.
##### > setFlag() : `void`
Set or clear a flag on an account. See [UserAccountFlags](UserAccountFlags.md).

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
`$flag` | `int` | One of the `UserAccountFlags` constants.
`$state` | `bool` | True to set the flag, false to clear it.
##### > hasPermission() : `bool`
Check if an account has a permission. The `ALL_PERMISSIONS` flag gives all permissions. An account with the `ACCOUNT_DISABLED` flag has no permissions.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
`$permission` | `int` | Permission defined by the application.
##### > setPermission() : `void`
Give a permission to an account, or take it away.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
`$permission` | `int` | Permission defined by the application.
`$state` | `bool` | True to give the permission, false to take it away.
##### > deleteAccount() : `bool`
Delete an account with its sessions, permissions, OAuth identities, OAuth link states, verification and password reset. Returns false if no account has the ID.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
