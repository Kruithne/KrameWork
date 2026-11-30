## KrameWork\HTTP\RouteResponse

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Constants** - Constants exposed by this class.
* **Properties** - Properties exposed by this class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`RouteResponse` contains the status, headers and body of a response from the [Router](Router.md). Return it from a handler to set the status or headers yourself. `Router::handle()` returns it, so you can test routes without a web server.

Header names are not case-sensitive.
___
### Examples
```php
$router->post('/login', function (RouteRequest $req) {
	if (!Auth::login($req->getFormData()))
		return 401;

	return RouteResponse::redirect('/account', 303);
});

$router->json('/api/posts', fn(RouteRequest $req) => RouteResponse::json(['id' => 1], 201));
```
___
### Constants
Below is a table containing all constants exposed by the `RouteResponse` class.

constant | value | description
--- | --- | ---
`STATUS_TEXT` | array | Reason phrases of common status codes, by code.
`CONTENT_TYPE_HTML` | text/html; charset=utf-8 | Content type of an HTML response.
`CONTENT_TYPE_TEXT` | text/plain; charset=utf-8 | Content type of a plain text response.
`CONTENT_TYPE_JSON` | application/json | Content type of a JSON response.
___
### Properties
property | type | description
--- | --- | ---
`$status` | `int` | HTTP status code.
`$body` | `string` | Body of the response.
___
### Functions
##### > __construct() : `void`
RouteResponse constructor.

parameter | type | description
--- | --- | ---
`$status` | `int` | HTTP status code. Default is 200.
`$body` | `string` | Body of the response. Default is empty.
`$headers` | `array` | Headers of the response, by name. Default is empty.
##### > RouteResponse::html() : `RouteResponse`
Create an HTML response.

parameter | type | description
--- | --- | ---
`$body` | `string` | HTML body.
`$status` | `int` | HTTP status code. Default is 200.
##### > RouteResponse::text() : `RouteResponse`
Create a plain text response.

parameter | type | description
--- | --- | ---
`$body` | `string` | Text body.
`$status` | `int` | HTTP status code. Default is 200.
##### > RouteResponse::json() : `RouteResponse`
Create a JSON response.

parameter | type | description
--- | --- | ---
`$data` | `mixed` | Data to encode as JSON.
`$status` | `int` | HTTP status code. Default is 200.

exception | reason
--- | ---
`JsonException` | The data cannot be encoded as JSON.
##### > RouteResponse::redirect() : `RouteResponse`
Create a redirect response.

parameter | type | description
--- | --- | ---
`$url` | `string` | URL to redirect to.
`$status` | `int` | HTTP status code. Default is 302.
##### > RouteResponse::getStatusText() : `string`
Get the reason phrase of a status code. Returns an empty string for an unknown status code.

parameter | type | description
--- | --- | ---
`$status` | `int` | HTTP status code.
##### > setHeader() : `void`
Set a header. This replaces a header with the same name.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the header.
`$value` | `string` | Value of the header.
##### > getHeader() : `string|null`
Get the value of a header. Returns null if the header is not set.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the header.
##### > removeHeader() : `void`
Remove a header.

parameter | type | description
--- | --- | ---
`$name` | `string` | Name of the header.
##### > getHeaders() : `array`
Get all headers, by name.
##### > merge() : `void`
Copy the status, body and headers of another response into this response. Headers of the other response replace headers with the same name.

parameter | type | description
--- | --- | ---
`$response` | `RouteResponse` | Response to copy from.
##### > send() : `void`
Send the status, headers and body to the client.
