## KrameWork\HTTP\Router

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`Router` sends each request to the handler of the first route that matches it. It extends [RouteGroup](RouteGroup.md). Use the `RouteGroup` functions to add routes, groups, features and error documents.

A handler gets one [RouteRequest](RouteRequest.md). The value that the handler returns sets the response:

value | response
--- | ---
`string` or `Stringable` (for example a `Template` or a `Module`) | HTML body.
`array` or another `object` | JSON body.
[RouteResponse](RouteResponse.md) | The status, headers and body of the response object.
`int` of 400 or more | The error document for the status code.
`int` less than 400 | The status code with an empty body.
`null` | The output from `echo` in the handler, as HTML. If there is no output, the body is empty.

The router checks routes in the order that you add them. A path that matches no route gets 404. A path that matches a route but not its method gets 405 and an `Allow` header. A route that accepts GET also accepts HEAD. The router removes the body of a HEAD response.

Route paths can contain parameters and a trailing wildcard:
- `/news/:slug` matches `/news/hello`. `$req->param('slug')` returns `hello`.
- `/files/*` matches `/files/a/b`. `$req->param('*')` returns `a/b`.

The router decodes the path before it matches it. It removes empty, `.` and `..` segments.

Use `fallback()` to handle paths that match no route, for example pages that are stored in a database. The router runs the fallback route only if no route matches the path and no group contains the path. If a route matches the path but not the method, the response is 405, not the fallback. The fallback handler returns 404 if it has no content for the path.

To find an error document, the router checks the group of the matched route, then the groups that contain it, then the router. If no route matches, it starts at the group with the longest prefix that contains the path. If there is no error document, the response is plain text, for example `404 Not Found`.

If a GET or HEAD response has status 200 and an `ETag` header, and the client sends the same ETag in `If-None-Match`, the router changes the response to 304 with no body. The client then uses its stored copy. Set the `ETag` header in the handler, or use `etag()` to set it from a hash of the body. Also set `Cache-Control`, for example `no-cache`, so the client checks the ETag on each request.

If you give an [ErrorHandler](../Runtime/ErrorHandler.md), the router logs exceptions from handlers and shows the 500 error document. Without an error handler, the router does not catch exceptions.

The web server must send all requests for pages to one front controller:
- Apache: `FallbackResource /index.php`
- nginx: `try_files $uri /index.php;`
___
### Examples
A website with pages, an admin area and error documents:
```php
$router = new Router($sessions, $users, $errorHandler);

$router->errorTemplate(__DIR__ . '/views/error.php');
$router->error(401, fn() => RouteResponse::redirect('/login'));

$router->get('/', fn() => new Template(__DIR__ . '/views/home.php'));
$router->get('/news/:slug', fn(RouteRequest $req) => News::render($req->param('slug')));
$router->get('/account', fn(RouteRequest $req) => Account::render($req->getSession()))->requireLogin()->noCache();

$admin = $router->group('/admin')->requirePermission(Permission::ADMIN)->noRobots()->noCache();
$admin->get('/', fn() => new Template(__DIR__ . '/views/admin.php'));
$admin->post('/users/:id/ban', fn(RouteRequest $req) => Admin::ban((int) $req->param('id')))->requireCSRF();

$router->dispatch();
```

A JSON API. The `/api` group shows JSON error documents, and its 401 error is not a redirect:
```php
$api = $router->group('/api')->jsonErrors()->noCache();

$api->json('/status', fn() => ['ok' => true], 'GET');

$api->json('/posts', function (RouteRequest $req) {
	$data = $req->getJSON();
	if (!\is_string($data->title ?? null))
		return 422;

	return RouteResponse::json(['id' => Posts::create($data->title)], 201);
})->requireLogin()->requireCSRF();
```

Pages that the client can revalidate. `etag()` hashes the body, so it saves bandwidth but the page still renders. An ETag from the article version lets the handler skip the render:
```php
$router->group('/guides')->etag();

$router->get('/news/:slug', function (RouteRequest $req) {
	$article = News::find($req->param('slug'));
	if ($article === null)
		return 404;

	$etag = '"' . $article->id . '-' . $article->updated . '"';
	if ($req->matchesETag($etag))
		return new RouteResponse(304, '', ['ETag' => $etag]);

	return new RouteResponse(200, News::render($article), ['ETag' => $etag, 'Content-Type' => RouteResponse::CONTENT_TYPE_HTML, 'Cache-Control' => 'no-cache']);
});
```

A GitHub webhook:
```php
$router->webhook('/hooks/github', new GitHubWebhook($secret), function (RouteRequest $req, object $payload) {
	if (GitHubWebhook::getEvent() === 'push' && GitHubWebhook::getBranch($payload) === 'main')
		Deploy::run();

	return 204;
});
```

Pages stored in a database. Routes that you add in code have priority:
```php
$router->get('/', fn() => new Template(__DIR__ . '/views/home.php'));

$router->fallback(function (RouteRequest $req) {
	$page = Pages::find($req->path);
	if ($page === null)
		return 404;

	return Pages::render($page);
});
```

Test a route without a web server:
```php
$response = $router->handle('GET', '/news/hello');
```
___
### Functions
##### > __construct() : `void`
Router constructor.

parameter | type | description
--- | --- | ---
`$sessions` | `UserSessionManager\|null` | Session manager for `RouteRequest::getSession()` and the login features. Default is null.
`$users` | `UserManager\|null` | User manager for the permission feature. Default is null.
`$errorHandler` | `ErrorHandler\|null` | Error handler that logs exceptions from handlers. If null, exceptions are not caught. Default is null.
##### > dispatch() : `void`
Handle the current request and send the response to the client.
##### > fallback() : `Route`
Set the route that handles requests that match no other route and are not in a group. The route parameter `*` contains the full path. A second call replaces the fallback route.

parameter | type | description
--- | --- | ---
`$handler` | `callable` | Handler that gets the `RouteRequest`.
`$methods` | `string\|string[]` | Request method, or a list of request methods. Default is `GET`.
##### > handle() : `RouteResponse`
Handle a request and return the response. Nothing is sent to the client.

parameter | type | description
--- | --- | ---
`$method` | `string` | Request method.
`$uri` | `string` | Request URI. The query string is ignored.
`$body` | `string` | Raw request body. Default is empty.
`$headers` | `array` | Request headers, by name. Default is empty.

exception | reason
--- | ---
`Throwable` | A handler throws and the router has no error handler.
