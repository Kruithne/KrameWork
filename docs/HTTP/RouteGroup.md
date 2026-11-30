## KrameWork\HTTP\RouteGroup

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`RouteGroup` contains routes with a shared path prefix, shared features and shared error documents. [Router](Router.md) extends this class. Use `group()` on the router or on a group to make a group.

A group gets the features and error documents of the groups that contain it. A route gets the features of its groups first, then its own features.

The feature functions (`with()`, `etag()`, `noCache()`, `noRobots()`, `headers()`, `requireLogin()`, `requireFlag()`, `requirePermission()` and `requireCSRF()`) are also on [Route](Route.md).
___
### Examples
```php
$admin = $router->group('/admin')->requirePermission(Permission::ADMIN)->noRobots();
$admin->error(403, fn() => new Template(__DIR__ . '/views/admin-denied.php'));
$admin->get('/', fn() => new Template(__DIR__ . '/views/admin.php'));
```
___
### Functions
##### > __construct() : `void`
RouteGroup constructor. Use `group()` instead.

parameter | type | description
--- | --- | ---
`$router` | `Router` | Router that contains the group.
`$prefix` | `string` | Path prefix of the group, for example `/admin`. Default is empty.
`$parent` | `RouteGroup\|null` | Group that contains this group. Default is null.
##### > get() : `Route`
Add a route for GET requests. The route also accepts HEAD requests.

parameter | type | description
--- | --- | ---
`$path` | `string` | Path of the route, after the prefix of the group.
`$handler` | `callable` | Handler that gets the `RouteRequest`.
##### > post() : `Route`
Add a route for POST requests. The parameters are the same as `get()`.
##### > put() : `Route`
Add a route for PUT requests. The parameters are the same as `get()`.
##### > patch() : `Route`
Add a route for PATCH requests. The parameters are the same as `get()`.
##### > delete() : `Route`
Add a route for DELETE requests. The parameters are the same as `get()`.
##### > route() : `Route`
Add a route for one or more request methods.

parameter | type | description
--- | --- | ---
`$methods` | `string\|string[]` | Request method, or a list of request methods.
`$path` | `string` | Path of the route, after the prefix of the group.
`$handler` | `callable` | Handler that gets the `RouteRequest`.
##### > json() : `Route`
Add a route for a JSON API endpoint. For methods other than GET and HEAD, the route returns 415 if the content type is not `application/json`, and 400 if the body is not a JSON object. Use `RouteRequest::getJSON()` in the handler to get the body.

parameter | type | description
--- | --- | ---
`$path` | `string` | Path of the route, after the prefix of the group.
`$handler` | `callable` | Handler that gets the `RouteRequest`.
`$methods` | `string\|string[]` | Request method, or a list of request methods. Default is `POST`.
##### > webhook() : `Route`
Add a POST route for signed webhook deliveries. The route returns 401 if the signature is not valid, and 400 if the payload is not valid.

parameter | type | description
--- | --- | ---
`$path` | `string` | Path of the route, after the prefix of the group.
`$webhook` | `Webhook` | [Webhook](Webhook.md) that verifies and decodes the deliveries.
`$handler` | `callable` | Handler that gets the `RouteRequest` and the decoded payload object.
##### > group() : `RouteGroup`
Add a group inside this group. The new group gets the features and error documents of this group.

parameter | type | description
--- | --- | ---
`$prefix` | `string` | Path prefix, after the prefix of this group.
##### > error() : `static`
Set the error document for a status code. The handler returns a value in the same way as a route handler. The response gets the status code, unless the handler returns a `RouteResponse`. For example, return `RouteResponse::redirect('/login')` for 401.

parameter | type | description
--- | --- | ---
`$status` | `int` | HTTP status code.
`$handler` | `callable` | Handler that gets the `RouteRequest` and the status code.
##### > defaultError() : `static`
Set the error document for all status codes that have no error document of their own in this group.

parameter | type | description
--- | --- | ---
`$handler` | `callable` | Handler that gets the `RouteRequest` and the status code.
##### > errorTemplate() : `static`
Use a [Template](../MVC/Template.md) as the default error document. The template gets `$code` (for example `404`) and `$text` (for example `Not Found`).

parameter | type | description
--- | --- | ---
`$file` | `string` | Path to the template file.
##### > jsonErrors() : `static`
Use a JSON object as the default error document, for example `{"status":404,"error":"Not Found"}`.
##### > getErrorHandler() : `Closure|null`
Get the error document handler for a status code. Checks this group first, then the groups that contain it. Returns null if no group has an error document for the status code.

parameter | type | description
--- | --- | ---
`$status` | `int` | HTTP status code.
##### > getFeatures() : `IRouteFeature[]`
Get the features of the groups that contain this group, then the features of this group.
##### > getPrefix() : `string`
Get the path prefix of the group.
##### > contains() : `bool`
Check if a path is inside the prefix of the group. `/api` contains `/api` and `/api/posts`, but not `/apix`.

parameter | type | description
--- | --- | ---
`$path` | `string` | Request path.
##### > with() : `static`
Add a feature.

parameter | type | description
--- | --- | ---
`$feature` | `IRouteFeature` | [IRouteFeature](IRouteFeature.md) to add.
##### > etag() : `static`
Set the `ETag` header of a 200 response to a hash of its body. The router returns 304 if the client sends the same ETag in `If-None-Match`. Does nothing if the handler set an `ETag` header.
##### > noCache() : `static`
Set the `Cache-Control` header to `no-store`.
##### > noRobots() : `static`
Set the `X-Robots-Tag` header to `noindex, nofollow`.
##### > headers() : `static`
Add headers to the response, for example a [CSPHeader](CSPHeader.md).

parameter | type | description
--- | --- | ---
`...$headers` | `IHTTPHeader` | Headers to add.
##### > requireLogin() : `static`
Return 401 if the request has no session.
##### > requireFlag() : `static`
Return 401 if the request has no session, or 403 if the user account does not have the flag. The flags are read with the session.

parameter | type | description
--- | --- | ---
`$flag` | `int` | One of the [UserAccountFlags](../Users/UserAccountFlags.md) constants, or a flag defined by the application.
##### > requirePermission() : `static`
Return 401 if the request has no session, or 403 if the user account does not have the permission. The router must have a `UserManager`.

parameter | type | description
--- | --- | ---
`$permission` | `int` | Permission defined by the application.
##### > requireCSRF() : `static`
Return 401 if the request has no session, or 403 if the CSRF token of the session is not sent. The token is read from the `X-CSRF-Token` header, or else from the `csrf_token` form field. Use `UserSession::getCSRFToken()` to get the token.
