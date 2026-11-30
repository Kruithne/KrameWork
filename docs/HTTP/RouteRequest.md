## KrameWork\HTTP\RouteRequest

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Properties** - Properties exposed by this class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`RouteRequest` is a request that matched a route. The [Router](Router.md) gives it to each handler and each feature.

The request reads the session once, on the first call to `getSession()`. A route that does not use the session does not read the database.
___
### Examples
```php
$router->post('/posts/:id/comments', function (RouteRequest $req) {
	$session = $req->getSession();
	$text = $req->getFormData()['text'] ?? '';

	return Comments::add((int) $req->param('id'), $session?->userID, $text);
});
```
___
### Properties
property | type | description
--- | --- | ---
`$method` | `string` | Request method, in upper case.
`$path` | `string` | Request path, without the query string.
___
### Functions
##### > __construct() : `void`
RouteRequest constructor. The router makes the request.

parameter | type | description
--- | --- | ---
`$method` | `string` | Request method, in upper case.
`$path` | `string` | Request path, without the query string.
`$params` | `array` | Values of the route parameters, by name. Default is empty.
`$body` | `string` | Raw request body. Default is empty.
`$headers` | `array` | Request headers, by name. Default is empty.
`$sessions` | `UserSessionManager\|null` | Session manager to find the session of the request. Default is null.
`$users` | `UserManager\|null` | User manager to check permissions. Default is null.
##### > param() : `string|null`
Get the value of a route parameter. A trailing `*` in the route stores the rest of the path in the `*` parameter. Returns null if the route has no parameter with the name.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the parameter, without the `:`.
##### > getParams() : `array`
Get the values of all route parameters, by name.
##### > getBody() : `string`
Get the raw request body.
##### > getHeader() : `string|null`
Get the value of a request header. The name is not case-sensitive. Returns null if the header was not sent.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the header.
##### > matchesETag() : `bool`
Check if the `If-None-Match` header of the request contains an ETag. The `W/` prefix is ignored. The value `*` matches all ETags.

parameter | type | description
--- | --- | ---
`$etag` | `string` | ETag to find, with quotes. For example `"a1b2"`.
##### > getContentType() : `string`
Get the content type of the request, in lower case and without parameters. Returns an empty string if the header was not sent.
##### > isJSON() : `bool`
Check if the request content type is `application/json`.
##### > getJSON() : `object`
Get the request body decoded as a JSON object.

exception | reason
--- | ---
`InvalidRequestTypeException` | The body is not a JSON object.
##### > getFormData() : `array`
Get the submitted form data. Returns an empty array if the request has no form data.
##### > getSession() : `UserSession|null`
Get the [UserSession](../Users/UserSession.md) of the request. Returns null if the request has no valid session, or the router has no session manager.
##### > getUsers() : `UserManager`
Get the [UserManager](../Users/UserManager.md) of the router.

exception | reason
--- | ---
`LogicException` | The router has no user manager.
