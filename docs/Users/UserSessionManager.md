## KrameWork\Users\UserSessionManager

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`UserSessionManager` creates, finds and ends user sessions. It keeps sessions in the `user_sessions` table. See [UserTables](UserTables.md).

A cookie identifies the session of the current request. The cookie is `HttpOnly` and `SameSite=Lax`. It is `Secure` when the request uses HTTPS. Behind a reverse proxy that handles TLS, PHP can see the request as HTTP. In that case, set `$secureCookie` to `true`.

`create()`, `get()`, `end()` and `endAll()` do not use cookies. `start()`, `getCurrent()` and `endCurrent()` use the session cookie.

A session expires on the server after the absolute lifetime (`$lifetime`, counted from `created`) or after the idle timeout (`$idleTimeout`, counted from the last activity). `get()` and `getCurrent()` do not return an expired session and delete it. `get()` records the activity of a session, at most one write in `ACTIVITY_INTERVAL` (60) seconds for each session. `create()` and `start()` delete all expired sessions. The cookie expires `$lifetime` seconds after `start()`. To end a session before it expires, call `end()`, `endCurrent()` or `endAll()`.

A production site should use a cookie name with the `__Host-` prefix and set `$secureCookie` to `true`. The browser then accepts the cookie only with the `Secure` flag, from the same host and for the path `/`. If the cookie name has the `__Host-` or `__Secure-` prefix and the cookie is not `Secure`, `start()` and `endCurrent()` throw `\InvalidArgumentException`.

An application that keeps its accounts in its own tables can set `$sessionTable` and `$accountTable`. The session table must have the same columns as `user_sessions`. The account table must have the columns `id` and `flags`. Table names are put directly in the SQL, so do not use user input for them.

`get()` and `getCurrent()` do not return the session of an account that has one of the `$blockedFlags`. The default is `ACCOUNT_DISABLED`.

For a CSRF token, see [UserSession](UserSession.md).
___
### Examples
Start a session after a login:
```php
$sessions = new UserSessionManager($db);
$sessions->start($userID);
```

Get the session of the current request:
```php
$session = $sessions->getCurrent();
if ($session === null)
	return 401;
```

Always set the `Secure` flag, for example behind a reverse proxy:
```php
$sessions = new UserSessionManager($db, secureCookie: true);
```

Production settings with a `__Host-` cookie name, a lifetime of 8 hours and an idle timeout of 30 minutes:
```php
$sessions = new UserSessionManager($db, '__Host-session_id', 28800, 1800, true);
```

Delete expired sessions, for example in a scheduled task:
```php
$count = $sessions->purgeExpired();
```

Log out:
```php
$sessions->endCurrent();
```

End all sessions of an account, for example after you disable the account:
```php
$sessions->endAll($userID);
```

Use application tables and block more account flags:
```php
$sessions = new UserSessionManager($db, sessionTable: 'sessions', accountTable: 'users', blockedFlags: UserAccountFlags::ACCOUNT_DISABLED | UserAccountFlags::REQUIRES_VERIFICATION);
```
___
### Functions
##### > __construct() : `void`
UserSessionManager constructor.

parameter | type | description
--- | --- | ---
`$db` | `Generic` | Database that contains the user tables.
`$cookieName` | `string` | Name of the session cookie. **Default: `session_id`**.
`$lifetime` | `int` | Absolute lifetime of a session in seconds, counted from its creation. The session cookie expires after the same time. **Default: 2592000 (30 days)**.
`$idleTimeout` | `int` | Time in seconds without activity after which a session expires. **Default: 604800 (7 days)**.
`$secureCookie` | `bool\|null` | Set the `Secure` flag on the session cookie. Null uses `HTTPContext::isSecure()`. **Default: null**.
`$sessionTable` | `string` | Name of the table that contains the sessions. **Default: `user_sessions`**.
`$accountTable` | `string` | Name of the table that contains the accounts. It must have the columns `id` and `flags`. **Default: `user_accounts`**.
`$blockedFlags` | `int` | Account flags that stop a session. **Default: `UserAccountFlags::ACCOUNT_DISABLED`**.
##### > create() : `UserSession`
Create a session for an account. This does not set a cookie. This deletes all expired sessions.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.

exception | reason
--- | ---
`UnknownUserException` | No account has the ID.
##### > start() : `UserSession`
Create a session for an account and set the session cookie. If the request already has a session cookie, this ends that session. Call it before output starts.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.

exception | reason
--- | ---
`UnknownUserException` | No account has the ID.
##### > get() : `UserSession|null`
Get a session by ID and record the activity of the session. Returns null if the session does not exist, has expired or the account has one of the `$blockedFlags`. An expired session is deleted.

parameter | type | description
--- | --- | ---
`$sessionID` | `string` | ID of the session.
##### > getCurrent() : `UserSession|null`
Get the session of the current request from the session cookie. Returns null if the request has no valid session, the session has expired or the account has one of the `$blockedFlags`.
##### > end() : `void`
End a session. This does not remove a cookie.

parameter | type | description
--- | --- | ---
`$sessionID` | `string` | ID of the session.
##### > endCurrent() : `void`
End the session of the current request and remove the session cookie. The removal uses the same `Secure` flag as `start()`, so the browser accepts it.
##### > endAll() : `void`
End all sessions of an account.

parameter | type | description
--- | --- | ---
`$userID` | `int` | ID of the user account.
##### > purgeExpired() : `int`
Delete all sessions that are older than the lifetime or that were not active for the idle timeout. Returns the number of deleted sessions.
##### > refresh() : `void`
Set the `updated` time of all sessions of the given accounts to now. Use this to tell clients that the account data changed.

parameter | type | description
--- | --- | ---
`...$userIDs` | `int` | IDs of the user accounts.
