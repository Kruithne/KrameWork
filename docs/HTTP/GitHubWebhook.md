## KrameWork\HTTP\GitHubWebhook

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Constants** - Constants exposed by this class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`GitHubWebhook` verifies and decodes GitHub webhook deliveries. It extends [Webhook](Webhook.md) and reads the signature from the `X-Hub-Signature-256` header.

Set a secret on the webhook in GitHub. Give the same secret to the constructor. You can set the content type on GitHub to `application/json` or `application/x-www-form-urlencoded`.

To stop repeated deliveries, keep the `X-GitHub-Delivery` ID and reject an ID that you already have.
___
### Examples
Receive pushes to the `main` branch:
```php
$webhook = new GitHubWebhook((string) \getenv('WEBHOOK_SECRET'));

try {
	$payload = $webhook->receive();
} catch (WebhookException $e) {
	\http_response_code(401);
	exit;
}

if (GitHubWebhook::getEvent() !== 'push' || GitHubWebhook::getBranch($payload) !== 'main') {
	\http_response_code(200);
	exit;
}

// deploy
```
___
### Constants
Below is a table containing all constants exposed by the `GitHubWebhook` class.

constant | value | description
--- | --- | ---
`SIGNATURE_HEADER` | X-Hub-Signature-256 | Header that contains the signature.
`SIGNATURE_PREFIX` | sha256= | Text in front of the hex digest in the signature.
`EVENT_HEADER` | X-GitHub-Event | Header that contains the event name.
`BRANCH_PREFIX` | refs/heads/ | Start of a branch ref.
___
### Functions
##### > __construct() : `void`
GitHubWebhook constructor.

parameter | type | description
--- | --- | ---
`$secret` | `string` | Webhook secret set on GitHub.

exception | reason
--- | ---
`InvalidArgumentException` | The secret is empty.
##### > GitHubWebhook::getEvent() : `string|null`
Get the event name of the current request, for example `push` or `ping`. Returns null if the header is not set.
##### > GitHubWebhook::getBranch() : `string|null`
Get the branch name of a push payload. Returns null if the ref is not a branch. A tag ref such as `refs/tags/main` returns null. A branch name with slashes, such as `feature/foo`, is returned in full.

parameter | type | description
--- | --- | ---
`$payload` | `object` | Decoded webhook payload.
