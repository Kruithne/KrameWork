## KrameWork\HTTP\IRouteFeature

***Table of Contents***
* **Overview** - Information about the interface.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the interface.

___
### Overview
`IRouteFeature` is a check or a change that a route applies before its handler runs. Add a feature to a [Route](Route.md) or a [RouteGroup](RouteGroup.md) with `with()`.

A feature can change the response, for example to add a header. To stop the request, it returns a status code. The router then shows the error document for that status code, and the handler does not run.

KrameWork has these features in the `KrameWork\HTTP\Features` namespace. Each feature has a shortcut function on `Route` and `RouteGroup`.

To change the response after the handler runs, implement `IRouteResponseFeature`. It extends `IRouteFeature` with `finish()`. The router calls `finish()` after the handler, but not if the request stops with an error status.

class | shortcut | description
--- | --- | ---
`ETag` | `etag()` | Sets `ETag` to a hash of the body of a 200 response.
`NoCache` | `noCache()` | Sets `Cache-Control: no-store`.
`NoRobots` | `noRobots()` | Sets `X-Robots-Tag: noindex, nofollow`.
`ResponseHeaders` | `headers()` | Adds `IHTTPHeader` headers.
`RequireLogin` | `requireLogin()` | Returns 401 if the request has no session.
`RequireFlag` | `requireFlag()` | Returns 401 if there is no session, or 403 if the account does not have the flag.
`RequirePermission` | `requirePermission()` | Returns 401 if there is no session, or 403 if the account does not have the permission.
`RequireCSRF` | `requireCSRF()` | Returns 401 if there is no session, or 403 if the CSRF token is not sent.
___
### Examples
A feature that allows only requests from the local network:
```php
class LocalOnly implements IRouteFeature
{
	public function apply(RouteRequest $request, RouteResponse $response): ?int {
		return \str_starts_with(HTTPContext::getRemoteAddress(), '192.168.') ? null : 403;
	}
}

$router->group('/internal')->with(new LocalOnly());
```
___
### Functions
##### > apply() : `int|null`
Apply the feature to a request. Returns a status code to stop the request, or null to continue.

parameter | type | description
--- | --- | ---
`$request` | `RouteRequest` | Request that matched the route.
`$response` | `RouteResponse` | Response of the request.
##### > finish() : `void`
Only on `IRouteResponseFeature`. Change the response after the handler runs.

parameter | type | description
--- | --- | ---
`$request` | `RouteRequest` | Request that matched the route.
`$response` | `RouteResponse` | Response from the handler.
