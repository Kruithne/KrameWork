## KrameWork\Users\Schema

***Table of Contents***
* **Overview** - Information about the tables.
* **Examples** - Usage examples.

___
### Overview
The user system keeps its data in the tables below. KrameWork supplies SQL revision files for these tables. Apply them with a [SchemaManager](../Database/SchemaManager.md) on the `users` track.

There is one directory of revision files for each `DatabaseType` (`MYSQL`, `POSTGRESQL`, `SQLITE` or `MSSQL`). `getSchemaDirectory()` returns the directory for the type. The files differ only in the SQL for the auto-increment `id` column.

The tables use unquoted names and the default schema of the connection. All tables are created, also when the application does not use OAuth.

User IDs are `BIGINT` values (`INTEGER` on SQLite). The managers read the ID of a new account with `getLastInsertID()`.

table | used by
--- | ---
`user_accounts` | `UserManager`, `UserSessionManager`, `OAuthManager`
`user_sessions` | `UserSessionManager`, `UserManager::deleteAccount()`
`user_verification_codes` | `UserManager`
`user_reset_tokens` | `UserManager`
`user_permissions` | `UserManager`
`oauth_accounts` | `OAuthManager`, `UserManager::deleteAccount()`
`oauth_states` | `OAuthManager`, `UserManager::deleteAccount()`
`user_throttles` | `UserThrottle`, `UserManager`

All times are Unix times in seconds.

`user_sessions` has the columns `created` (creation of the session), `updated` (last change of the account data, see `UserSessionManager::refresh()`) and `last_active` (last activity of the session). `UserSessionManager` uses `created` and `last_active` for the absolute lifetime and the idle timeout. A new session deletes the expired sessions.

The tables store a SHA-256 hash of each session ID, verification token, verification code, password reset token and OAuth state token. A leaked table does not give these values.

`oauth_states` also stores the PKCE code verifier, the redirect URI, the provider and, for a link, the user ID of each login. The code verifier is stored as plain text, because the token request sends it. It is not useful without the authorization code and the client secret.

`user_throttles` stores a SHA-256 hash of the action and subject of each counter. It holds no e-mail addresses and no IP addresses. A new counter deletes the expired counters.

> **Note**: Do not change these tables, and do not add revision files to the `users` track. A later KrameWork version can add revisions to this track. Keep application data in application tables with a `user_id` column.
___
### Examples
```php
$schema = new SchemaManager($db);
echo $schema->update('users', DatabaseType::MYSQL->getSchemaDirectory());
```
