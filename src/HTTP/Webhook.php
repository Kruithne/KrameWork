<?php
	namespace KrameWork\HTTP;

	require_once(__DIR__ . '/HTTPContext.php');

	class WebhookException extends \Exception {}

	/**
	 * Class Webhook
	 * Verify and decode webhook deliveries signed with HMAC-SHA256.
	 *
	 * @package KrameWork\HTTP
	 */
	class Webhook
	{
		const CONTENT_TYPE_JSON = 'application/json';
		const CONTENT_TYPE_FORM = 'application/x-www-form-urlencoded';
		const FORM_FIELD = 'payload';

		/**
		 * Webhook constructor.
		 *
		 * @api __construct
		 * @param string $secret Secret shared with the sender.
		 * @param string $header Name of the request header that contains the signature.
		 * @param string $prefix Text in front of the hex digest in the signature, for example 'sha256='.
		 * @throws \InvalidArgumentException
		 */
		public function __construct(private string $secret, private string $header, private string $prefix = '') {
			if ($secret === '')
				throw new \InvalidArgumentException('Webhook secret must not be empty.');
		}

		/**
		 * Get the name of the request header that contains the signature.
		 *
		 * @api getSignatureHeader
		 * @return string
		 */
		public function getSignatureHeader(): string {
			return $this->header;
		}

		/**
		 * Check a signature against a raw request body.
		 *
		 * @api verify
		 * @param string $body Raw request body.
		 * @param string|null $signature Value of the signature header.
		 * @return bool
		 */
		public function verify(string $body, ?string $signature): bool {
			if ($signature === null)
				return false;

			return \hash_equals($this->prefix . \hash_hmac('sha256', $body, $this->secret), $signature);
		}

		/**
		 * Verify a delivery and return the decoded payload.
		 * Accepts JSON and URL-encoded form bodies with the JSON in the 'payload' field.
		 *
		 * @api parse
		 * @param string $body Raw request body.
		 * @param string|null $signature Value of the signature header.
		 * @param string $contentType Content type of the request, without parameters.
		 * @return object
		 * @throws WebhookException
		 */
		public function parse(string $body, ?string $signature, string $contentType): object {
			if (!$this->verify($body, $signature))
				throw new WebhookException('Webhook signature is not valid.');

			if ($contentType === self::CONTENT_TYPE_FORM) {
				\parse_str($body, $fields);
				$json = $fields[self::FORM_FIELD] ?? null;
			} elseif ($contentType === self::CONTENT_TYPE_JSON) {
				$json = $body;
			} else {
				throw new WebhookException('Webhook content type is not supported.');
			}

			$payload = \is_string($json) ? \json_decode($json) : null;
			if (!\is_object($payload))
				throw new WebhookException('Webhook payload is not a JSON object.');

			return $payload;
		}

		/**
		 * Verify the current request and return the decoded payload.
		 *
		 * @api receive
		 * @return object
		 * @throws WebhookException
		 */
		public function receive(): object {
			return $this->parse(HTTPContext::getRequestContent(), HTTPContext::getRequestHeader($this->header), HTTPContext::getContentType(false));
		}
	}
