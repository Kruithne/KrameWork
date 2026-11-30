## KrameWork\HTTP\Webhook

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Constants** - Constants exposed by this class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`Webhook` verifies webhook deliveries that the sender signs with HMAC-SHA256. It decodes the payload after the signature check. For GitHub, use [GitHubWebhook](GitHubWebhook.md).

The signature is the hex digest of the HMAC of the raw request body, with an optional prefix. The class compares the signature in constant time.

The class accepts two content types:
- `application/json`: the body is the JSON payload.
- `application/x-www-form-urlencoded`: the `payload` field contains the JSON payload.

The signature does not include a time, so it cannot detect a delivery that is sent again. To stop repeated deliveries, keep the delivery ID that the sender gives and reject an ID that you already have.

The class does not send a response. The calling script sets the response status.
___
### Examples
Receive a delivery that has the signature in the `X-Gitea-Signature` header:
```php
$webhook = new Webhook((string) \getenv('WEBHOOK_SECRET'), 'X-Gitea-Signature');

try {
	$payload = $webhook->receive();
} catch (WebhookException $e) {
	\http_response_code(401);
	exit;
}
```

Check a body that you read yourself:
```php
$payload = $webhook->parse($body, $signature, 'application/json');
```
___
### Constants
Below is a table containing all constants exposed by the `Webhook` class.

constant | value | description
--- | --- | ---
`CONTENT_TYPE_JSON` | application/json | Content type of a JSON body.
`CONTENT_TYPE_FORM` | application/x-www-form-urlencoded | Content type of a form body.
`FORM_FIELD` | payload | Form field that contains the JSON payload.
___
### Functions
##### > __construct() : `void`
Webhook constructor.

parameter | type | description
--- | --- | ---
`$secret` | `string` | Secret shared with the sender.
`$header` | `string` | Name of the request header that contains the signature.
`$prefix` | `string` | Text in front of the hex digest in the signature, for example `sha256=`. Default is empty.

exception | reason
--- | ---
`InvalidArgumentException` | The secret is empty.
##### > getSignatureHeader() : `string`
Get the name of the request header that contains the signature.
##### > verify() : `bool`
Check a signature against a raw request body. Returns false if the signature is null or does not match.

parameter | type | description
--- | --- | ---
`$body` | `string` | Raw request body.
`$signature` | `string\|null` | Value of the signature header.
##### > parse() : `object`
Verify a delivery and return the decoded payload.

parameter | type | description
--- | --- | ---
`$body` | `string` | Raw request body.
`$signature` | `string\|null` | Value of the signature header.
`$contentType` | `string` | Content type of the request, without parameters.

exception | reason
--- | ---
`WebhookException` | The signature is not valid, the content type is not supported, or the payload is not a JSON object.
##### > receive() : `object`
Verify the current request and return the decoded payload. This calls `parse()` with the body, the signature header and the content type of the current request.

exception | reason
--- | ---
`WebhookException` | The signature is not valid, the content type is not supported, or the payload is not a JSON object.
