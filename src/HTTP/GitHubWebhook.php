<?php
	namespace KrameWork\HTTP;

	require_once(__DIR__ . '/Webhook.php');

	/**
	 * Class GitHubWebhook
	 * Verify and decode GitHub webhook deliveries.
	 *
	 * @package KrameWork\HTTP
	 */
	class GitHubWebhook extends Webhook
	{
		const SIGNATURE_HEADER = 'X-Hub-Signature-256';
		const SIGNATURE_PREFIX = 'sha256=';
		const EVENT_HEADER = 'X-GitHub-Event';
		const BRANCH_PREFIX = 'refs/heads/';

		/**
		 * GitHubWebhook constructor.
		 *
		 * @api __construct
		 * @param string $secret Webhook secret set on GitHub.
		 * @throws \InvalidArgumentException
		 */
		public function __construct(string $secret) {
			parent::__construct($secret, self::SIGNATURE_HEADER, self::SIGNATURE_PREFIX);
		}

		/**
		 * Get the event name of the current request.
		 * Returns null if the header is not set.
		 *
		 * @api getEvent
		 * @return string|null
		 */
		public static function getEvent(): ?string {
			return HTTPContext::getRequestHeader(self::EVENT_HEADER);
		}

		/**
		 * Get the branch name of a push payload.
		 * Returns null if the ref is not a branch.
		 *
		 * @api getBranch
		 * @param object $payload Decoded webhook payload.
		 * @return string|null
		 */
		public static function getBranch(object $payload): ?string {
			$ref = $payload->ref ?? null;
			if (!\is_string($ref) || !\str_starts_with($ref, self::BRANCH_PREFIX))
				return null;

			return \substr($ref, \strlen(self::BRANCH_PREFIX));
		}
	}
