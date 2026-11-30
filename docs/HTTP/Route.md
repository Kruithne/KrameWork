## KrameWork\HTTP\Route

***Table of Contents***
* **Overview** - Information about the class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`Route` contains a path, the methods it accepts and the handler that runs for it. Use the functions of [RouteGroup](RouteGroup.md), for example `get()`, to make a route.

A route has the same feature functions as `RouteGroup`: `with()`, `etag()`, `noCache()`, `noRobots()`, `headers()`, `requireLogin()`, `requireFlag()`, `requirePermission()` and `requireCSRF()`.
___
### Functions
##### > __construct() : `void`
Route constructor. Use `RouteGroup::route()` instead.

parameter | type | description
--- | --- | ---
`$methods` | `string[]` | Request methods that the route accepts.
`$path` | `string` | Path of the route. Use `:name` for a parameter and a trailing `*` for the rest of the path.
`$handler` | `callable` | Handler that gets the `RouteRequest`.
`$group` | `RouteGroup` | Group that contains the route.
##### > match() : `array|null`
Match a path against the route. Returns the values of the route parameters, by name, or null if the path does not match.

parameter | type | description
--- | --- | ---
`$path` | `string` | Request path.
##### > allows() : `bool`
Check if the route accepts a request method. A route that accepts GET also accepts HEAD.

parameter | type | description
--- | --- | ---
`$method` | `string` | Request method.
##### > getMethods() : `string[]`
Get the request methods that the route accepts.
##### > getGroup() : `RouteGroup`
Get the group that contains the route.
##### > getFeatures() : `IRouteFeature[]`
Get the features of the groups that contain the route, then the features of the route.
##### > run() : `mixed`
Run the handler of the route and return the value that the handler returns.

parameter | type | description
--- | --- | ---
`$request` | `RouteRequest` | Request that matched the route.
##### > Route::split() : `string[]`
Decode a path and split it into segments. Empty, `.` and `..` segments are removed.

parameter | type | description
--- | --- | ---
`$path` | `string` | Path to split.
