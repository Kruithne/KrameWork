## KrameWork\Users\UserThrottle

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`UserThrottle` counts attempts of an action for a subject in a fixed time window. It keeps the counters in the `user_throttles` table. See [UserTables](UserTables.md).

[UserManager](UserManager.md) uses `UserThrottle` to limit failed logins, password changes, registrations and password reset requests. An application can also use it to limit its own endpoints.

A window starts with the first attempt and ends `$window` seconds later. After the window ends, the count starts again at 1. The count is correct for parallel requests.

The table stores only a SHA-256 hash of the action and the subject. It holds no e-mail addresses and no IP addresses. A new counter deletes the expired counters.

Use a different action name for each limit. `UserManager` uses the action names `login`, `login_address`, `password_change`, `register` and `reset_address`.
___
### Examples
Limit a contact form to 3 messages for each client address in one hour:
```php
$throttle = new UserThrottle($db);

if (!$throttle->hit('contact', HTTPContext::getRemoteAddress(), 3, 3600))
	respond(['error' => 'Too many messages. Try again later.']);
```

Count only failed attempts:
```php
if (!$throttle->hit('api_key', $address, 10, 900))
	return 429;

if (checkKey($key))
	$throttle->forgive('api_key', $address);
```

Remove all counted attempts:
```php
$throttle->clear('api_key', $address);
```
___
### Functions
##### > __construct() : `void`
UserThrottle constructor.

parameter | type | description
--- | --- | ---
`$db` | `Generic` | Database that contains the `user_throttles` table.
##### > hit() : `bool`
Count one attempt of an action for a subject. Returns true if the attempt is in the limit. Returns false if the subject has more than `$limit` attempts in the window.

parameter | type | description
--- | --- | ---
`$action` | `string` | Name of the action, for example `login`.
`$subject` | `string` | Subject of the attempt, for example an e-mail address.
`$limit` | `int` | Maximum number of attempts in the window.
`$window` | `int` | Length of the window in seconds.
##### > forgive() : `void`
Remove one counted attempt of an action for a subject. The count does not go below zero.

parameter | type | description
--- | --- | ---
`$action` | `string` | Name of the action.
`$subject` | `string` | Subject of the attempt.
##### > clear() : `void`
Remove all counted attempts of an action for a subject.

parameter | type | description
--- | --- | ---
`$action` | `string` | Name of the action.
`$subject` | `string` | Subject of the attempt.
