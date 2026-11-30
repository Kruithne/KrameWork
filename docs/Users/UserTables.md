## KrameWork\Users\Schema

***Table of Contents***
* **Overview** - Information about the tables.
* **Examples** - Usage examples.

___
### Overview
The user system keeps its data in managed tables. Each table is a `ManagedTable`. See [ManagedTable](../Database/ManagedTable.md).

The tables use portable SQL, unquoted names and the default schema of the connection. They work on MySQL, PostgreSQL, SQLite and SQL Server. Use the meta table class for your database, for example `MySQLMetaTable`.

`UserAccountsTable` needs a `DatabaseType` (`MYSQL`, `POSTGRESQL`, `SQLITE` or `MSSQL`). The type sets the SQL for the auto-increment `id` column. The other tables do not need a type.

User IDs are `BIGINT` values (`INTEGER` on SQLite). The managers read the ID of a new account with `getLastInsertID()`.

class | table | used by
--- | --- | ---
`UserAccountsTable` | `user_accounts` | `UserManager`, `UserSessionManager`, `OAuthManager`
`UserSessionsTable` | `user_sessions` | `UserSessionManager`, `UserManager::deleteAccount()`
`UserVerificationCodesTable` | `user_verification_codes` | `UserManager`
`UserResetTokensTable` | `user_reset_tokens` | `UserManager`
`UserPermissionsTable` | `user_permissions` | `UserManager`
`OAuthAccountsTable` | `oauth_accounts` | `OAuthManager`, `UserManager::deleteAccount()`
`OAuthStatesTable` | `oauth_states` | `OAuthManager`, `UserManager::deleteAccount()`
`UserThrottlesTable` | `user_throttles` | `UserThrottle`, `UserManager`

All times are Unix times in seconds.

`user_sessions` has the columns `created` (creation of the session), `updated` (last change of the account data, see `UserSessionManager::refresh()`) and `last_active` (last activity of the session). `UserSessionManager` uses `created` and `last_active` for the absolute lifetime and the idle timeout. A new session deletes the expired sessions.

The tables store a SHA-256 hash of each session ID, verification token, verification code, password reset token and OAuth state token. A leaked table does not give these values.

`oauth_states` also stores the PKCE code verifier, the redirect URI, the provider and, for a link, the user ID of each login. The code verifier is stored as plain text, because the token request sends it. It is not useful without the authorization code and the client secret.

`user_throttles` stores a SHA-256 hash of the action and subject of each counter. It holds no e-mail addresses and no IP addresses. A new counter deletes the expired counters.

> **Note**: Do not add revisions to these tables. A later KrameWork version can add revisions, and the version numbers would conflict. Keep application data in application tables with a `user_id` column.
___
### Examples
```php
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

$manager->updateSchema();
```
