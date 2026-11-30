<?php
	namespace KrameWork\HTTP;

	use KrameWork\Users\UserManager;
	use KrameWork\Users\UserSession;
	use KrameWork\Users\UserSessionManager;

	require_once(__DIR__ . '/HTTPContext.php');

	/**
	 * Class RouteRequest
	 * A request that matched a route.
	 *
	 * @package KrameWork\HTTP
	 */
	class RouteRequest
	{
		/**
		 * RouteRequest constructor.
		 *
		 * @api __construct
		 * @param string $method Request method, in upper case.
		 * @param string $path Request path, without the query string.
		 * @param array<string, string> $params Values of the route parameters, by name.
		 * @param string $body Raw request body.
		 * @param array<string, string> $headers Request headers, by name.
		 * @param UserSessionManager|null $sessions Session manager to find the session of the request.
		 * @param UserManager|null $users User manager to check permissions.
		 */
		public function __construct(public readonly string $method, public readonly string $path, private array $params = [], private string $body = '', array $headers = [], private ?UserSessionManager $sessions = null, private ?UserManager $users = null) {
			foreach ($headers as $name => $value)
				$this->headers[\strtolower($name)] = $value;
		}

		/**
		 * Get the value of a route parameter.
		 * A trailing '*' in the route stores the rest of the path in the '*' parameter.
		 * Returns null if the route has no parameter with the name.
		 *
		 * @api param
		 * @param string $name Name of the parameter, without the ':'.
		 * @return string|null
		 */
		public function param(string $name): ?string {
			return $this->params[$name] ?? null;
		}

		/**
		 * Get the values of all route parameters, by name.
		 *
		 * @api getParams
		 * @return array<string, string>
		 */
		public function getParams(): array {
			return $this->params;
		}

		/**
		 * Get the raw request body.
		 *
		 * @api getBody
		 * @return string
		 */
		public function getBody(): string {
			return $this->body;
		}

		/**
		 * Get the value of a request header. The name is not case-sensitive.
		 * Returns null if the header was not sent.
		 *
		 * @api getHeader
		 * @param string $name Name of the header.
		 * @return string|null
		 */
		public function getHeader(string $name): ?string {
			return $this->headers[\strtolower($name)] ?? null;
		}

		/**
		 * Check if the If-None-Match header of the request contains an ETag.
		 * The W/ prefix is ignored. The value * matches all ETags.
		 *
		 * @api matchesETag
		 * @param string $etag ETag to find, with quotes. For example "a1b2".
		 * @return bool
		 */
		public function matchesETag(string $etag): bool {
			$header = $this->getHeader('If-None-Match');
			if ($header === null)
				return false;

			if (\trim($header) === '*')
				return true;

			$etag = self::removeWeakPrefix($etag);
			foreach (\explode(',', $header) as $candidate) {
				if (self::removeWeakPrefix(\trim($candidate)) === $etag)
					return true;
			}

			return false;
		}

		/**
		 * Remove the W/ prefix of a weak ETag.
		 *
		 * @internal
		 * @param string $etag ETag with or without the prefix.
		 * @return string
		 */
		private static function removeWeakPrefix(string $etag): string {
			return \str_starts_with($etag, 'W/') ? \substr($etag, 2) : $etag;
		}

		/**
		 * Get the content type of the request, in lower case and without parameters.
		 * Returns an empty string if the header was not sent.
		 *
		 * @api getContentType
		 * @return string
		 */
		public function getContentType(): string {
			$type = $this->getHeader('Content-Type') ?? '';
			$parting = \strpos($type, ';');
			if ($parting !== false)
				$type = \substr($type, 0, $parting);

			return \strtolower(\trim($type));
		}

		/**
		 * Check if the request content type is application/json.
		 *
		 * @api isJSON
		 * @return bool
		 */
		public function isJSON(): bool {
			return $this->getContentType() === 'application/json';
		}

		/**
		 * Get the request body decoded as a JSON object.
		 *
		 * @api getJSON
		 * @return object
		 * @throws InvalidRequestTypeException
		 */
		public function getJSON(): object {
			if ($this->json !== null)
				return $this->json;

			$decoded = \json_decode($this->body);
			if (!\is_object($decoded))
				throw new InvalidRequestTypeException('Request content is not a JSON object.');

			$this->json = $decoded;
			return $decoded;
		}

		/**
		 * Get the submitted form data.
		 * Returns an empty array if the request has no form data.
		 *
		 * @api getFormData
		 * @return array<int|string, mixed>
		 */
		public function getFormData(): array {
			$type = $this->getContentType();
			if ($type === 'multipart/form-data')
				return $_POST;

			if ($type !== 'application/x-www-form-urlencoded')
				return [];

			\parse_str($this->body, $data);
			return $data;
		}

		/**
		 * Get the session of the request. The session is read once, on the first call.
		 * Returns null if the request has no valid session, or the router has no session manager.
		 *
		 * @api getSession
		 * @return UserSession|null
		 */
		public function getSession(): ?UserSession {
			if (!$this->sessionLoaded) {
				$this->session = $this->sessions?->getCurrent();
				$this->sessionLoaded = true;
			}

			return $this->session;
		}

		/**
		 * Get the user manager of the router.
		 *
		 * @api getUsers
		 * @return UserManager
		 * @throws \LogicException
		 */
		public function getUsers(): UserManager {
			if ($this->users === null)
				throw new \LogicException('Router has no user manager.');

			return $this->users;
		}

		/**
		 * @var array<string, string>
		 */
		private array $headers = [];

		/**
		 * @var object|null
		 */
		private ?object $json = null;

		/**
		 * @var UserSession|null
		 */
		private ?UserSession $session = null;

		/**
		 * @var bool
		 */
		private bool $sessionLoaded = false;
	}
