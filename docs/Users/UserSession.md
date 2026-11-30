## KrameWork\Users\UserSession

***Table of Contents***
* **Overview** - Information about the class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`UserSession` is a logged-in session of a user account. [UserSessionManager](UserSessionManager.md) returns it.

property | type | description
--- | --- | ---
`sessionID` | `string` | ID of the session.
`userID` | `int` | ID of the user account.
`flags` | `int` | `UserAccountFlags` of the account when the session was read.
`updated` | `int` | Unix time of the last refresh of the session.

> **Note**: `UserSessionManager` does not return a session of an account with the `ACCOUNT_DISABLED` flag. It does not check the other flags.

The CSRF token of a session is an HMAC-SHA256 of the session ID. It needs no storage and it is bound to the session. A script on the page cannot compute it, because the session cookie is `HttpOnly`. Give the token to the page, and check it in each endpoint that changes state. See the CSRF example in [GettingStarted](GettingStarted.md).
___
### Functions
##### > __construct() : `void`
UserSession constructor.

parameter | type | description
--- | --- | ---
`$sessionID` | `string` | ID of the session.
`$userID` | `int` | ID of the user account.
`$flags` | `int` | Flags of the user account.
`$updated` | `int` | Unix time of the last refresh of the session.
##### > hasFlag() : `bool`
Check if the user account has a flag set.

parameter | type | description
--- | --- | ---
`$flag` | `int` | One of the `UserAccountFlags` constants.
##### > getCSRFToken() : `string`
Get the CSRF token of the session.
##### > checkCSRFToken() : `bool`
Check a CSRF token against the token of the session. The comparison takes the same time for each token.

parameter | type | description
--- | --- | ---
`$token` | `string` | Token from the request.
