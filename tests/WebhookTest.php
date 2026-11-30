<?php
	use KrameWork\HTTP\Webhook;
	use KrameWork\HTTP\WebhookException;

	require_once(__DIR__ . '/../src/HTTP/Webhook.php');

	class WebhookTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that verify() accepts a body signed with the secret and the prefix.
		 */
		public function testVerifyAcceptsValidSignature() {
			$webhook = new Webhook('secret', 'X-Signature', 'sha256=');
			$this->assertTrue($webhook->verify('{"a":1}', 'sha256=' . hash_hmac('sha256', '{"a":1}', 'secret')));
		}

		/**
		 * Test that verify() rejects a body that differs from the signed body.
		 */
		public function testVerifyRejectsChangedBody() {
			$webhook = new Webhook('secret', 'X-Signature');
			$this->assertFalse($webhook->verify('{"a":2}', hash_hmac('sha256', '{"a":1}', 'secret')));
		}

		/**
		 * Test that verify() rejects a missing signature.
		 */
		public function testVerifyRejectsMissingSignature() {
			$webhook = new Webhook('secret', 'X-Signature');
			$this->assertFalse($webhook->verify('{"a":1}', null));
		}

		/**
		 * Test that verify() returns false for a signature of the wrong length, and does not throw.
		 */
		public function testVerifyRejectsWrongLengthSignature() {
			$webhook = new Webhook('secret', 'X-Signature');
			$this->assertFalse($webhook->verify('{"a":1}', 'abc'));
		}

		/**
		 * Test that the constructor rejects an empty secret, so a missing secret cannot sign deliveries.
		 */
		public function testConstructorRejectsEmptySecret() {
			$this->expectException(InvalidArgumentException::class);
			new Webhook('', 'X-Signature');
		}

		/**
		 * Test that parse() decodes a signed JSON body.
		 */
		public function testParseDecodesJSONBody() {
			$body = '{"ref":"refs/heads/main"}';
			$payload = (new Webhook('secret', 'X-Signature'))->parse($body, hash_hmac('sha256', $body, 'secret'), 'application/json');

			$this->assertSame('refs/heads/main', $payload->ref);
		}

		/**
		 * Test that parse() decodes the JSON in the payload field of a signed form body.
		 */
		public function testParseDecodesFormBody() {
			$body = 'payload=' . urlencode('{"ref":"refs/heads/main"}');
			$payload = (new Webhook('secret', 'X-Signature'))->parse($body, hash_hmac('sha256', $body, 'secret'), 'application/x-www-form-urlencoded');

			$this->assertSame('refs/heads/main', $payload->ref);
		}

		/**
		 * Test that parse() throws for a body with a signature that is not valid.
		 */
		public function testParseRejectsInvalidSignature() {
			$this->expectException(WebhookException::class);
			(new Webhook('secret', 'X-Signature'))->parse('{"a":1}', hash_hmac('sha256', '{"a":1}', 'other'), 'application/json');
		}

		/**
		 * Test that parse() throws for a content type that is not JSON or form data.
		 */
		public function testParseRejectsUnsupportedContentType() {
			$this->expectException(WebhookException::class);
			(new Webhook('secret', 'X-Signature'))->parse('{"a":1}', hash_hmac('sha256', '{"a":1}', 'secret'), 'text/plain');
		}

		/**
		 * Test that parse() throws for a signed form body without a payload field.
		 */
		public function testParseRejectsFormBodyWithoutPayload() {
			$this->expectException(WebhookException::class);
			(new Webhook('secret', 'X-Signature'))->parse('other=1', hash_hmac('sha256', 'other=1', 'secret'), 'application/x-www-form-urlencoded');
		}
	}
