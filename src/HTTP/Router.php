<?php
	namespace KrameWork\HTTP;

	use KrameWork\Runtime\ErrorHandler;
	use KrameWork\Users\UserManager;
	use KrameWork\Users\UserSessionManager;

	require_once(__DIR__ . '/HTTPContext.php');
	require_once(__DIR__ . '/IRouteResponseFeature.php');
	require_once(__DIR__ . '/RouteGroup.php');

	/**
	 * Class Router
	 * Send each request to the handler of the first route that matches it.
	 *
	 * @package KrameWork\HTTP
	 */
	class Router extends RouteGroup
	{
		/**
		 * Router constructor.
		 *
		 * @api __construct
		 * @param UserSessionManager|null $sessions Session manager for RouteRequest::getSession() and the login features.
		 * @param UserManager|null $users User manager for the permission feature.
		 * @param ErrorHandler|null $errorHandler Error handler that logs exceptions from handlers. If null, exceptions are not caught.
		 */
		public function __construct(private ?UserSessionManager $sessions = null, private ?UserManager $users = null, private ?ErrorHandler $errorHandler = null) {
			parent::__construct($this);
		}

		/**
		 * Handle the current request and send the response to the client.
		 *
		 * @api dispatch
		 */
		public function dispatch(): void {
			$headers = HTTPContext::getRequestHeaders();
			$headers['content-type'] = HTTPContext::getContentType();

			$this->handle(HTTPContext::getRequestMethod(), HTTPContext::getRequestURI(), HTTPContext::getRequestContent(), $headers)->send();
		}

		/**
		 * Set the route that handles requests that match no other route.
		 * The fallback route runs only if no route matches the path and no group contains the path. The route parameter '*' contains the full path.
		 * Return 404 from the handler if it has no content for the path.
		 *
		 * @api fallback
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @param string|string[] $methods Request method, or a list of request methods.
		 * @return Route
		 */
		public function fallback(callable $handler, string|array $methods = 'GET'): Route {
			$this->fallback = new Route((array) $methods, '/*', $handler, $this);
			return $this->fallback;
		}

		/**
		 * Handle a request and return the response. Nothing is sent to the client.
		 *
		 * @api handle
		 * @param string $method Request method.
		 * @param string $uri Request URI. The query string is ignored.
		 * @param string $body Raw request body.
		 * @param array<string, string> $headers Request headers, by name.
		 * @return RouteResponse
		 * @throws \Throwable If a handler throws and the router has no error handler.
		 */
		public function handle(string $method, string $uri, string $body = '', array $headers = []): RouteResponse {
			$method = \strtoupper($method);
			$path = \parse_url($uri, \PHP_URL_PATH);
			$path = \is_string($path) && $path !== '' ? $path : '/';

			$request = new RouteRequest($method, $path, [], $body, $headers, $this->sessions, $this->users);
			$response = new RouteResponse();
			$group = $this->findGroup($path);
			$allowed = [];
			$status = null;

			try {
				$route = null;
				foreach ($this->routes as $candidate) {
					$params = $candidate->match($path);
					if ($params === null)
						continue;

					if (!$candidate->allows($method)) {
						\array_push($allowed, ...$candidate->getMethods());
						continue;
					}

					$route = $candidate;
					$request = new RouteRequest($method, $path, $params, $body, $headers, $this->sessions, $this->users);
					break;
				}

				if ($route === null && \count($allowed) === 0 && $group === $this && $this->fallback?->allows($method)) {
					$route = $this->fallback;
					$request = new RouteRequest($method, $path, $route->match($path) ?? [], $body, $headers, $this->sessions, $this->users);
				}

				if ($route !== null) {
					$group = $route->getGroup();
					$status = $this->run($route, $request, $response);
				} elseif (\count($allowed) > 0) {
					$response->setHeader('Allow', \implode(', ', \array_unique($allowed)));
					$status = 405;
				} else {
					$status = 404;
				}
			} catch (\Throwable $e) {
				$this->logException($e);
				$response = new RouteResponse();
				$status = 500;
			}

			if ($status !== null)
				$this->renderError($group, $request, $response, $status);

			self::applyETag($request, $response);

			if ($method === 'HEAD')
				$response->body = '';

			return $response;
		}

		/**
		 * Apply the features of a route, then run its handler.
		 *
		 * @internal
		 * @param Route $route Route that matched the request.
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null Error status code, or null if the response is complete.
		 */
		private function run(Route $route, RouteRequest $request, RouteResponse $response): ?int {
			foreach ($route->getFeatures() as $feature) {
				$status = $feature->apply($request, $response);
				if ($status !== null)
					return $status;
			}

			\ob_start();
			try {
				$result = $route->run($request);
			} finally {
				$output = (string) \ob_get_clean();
			}

			if ($result === null && $output !== '')
				$result = $output;

			$status = self::applyResult($result, $response);
			if ($status !== null)
				return $status;

			foreach ($route->getFeatures() as $feature) {
				if ($feature instanceof IRouteResponseFeature)
					$feature->finish($request, $response);
			}

			return null;
		}

		/**
		 * Change a 200 response to 304 with no body if the client has the same ETag.
		 *
		 * @internal
		 * @param RouteRequest $request Request of the response.
		 * @param RouteResponse $response Response of the request.
		 */
		private static function applyETag(RouteRequest $request, RouteResponse $response): void {
			if ($response->status !== 200 || ($request->method !== 'GET' && $request->method !== 'HEAD'))
				return;

			$etag = $response->getHeader('ETag');
			if ($etag !== null && $request->matchesETag($etag)) {
				$response->status = 304;
				$response->body = '';
			}
		}

		/**
		 * Write the error document for a status code into the response.
		 * Writes a plain text response if no error document is set or the error document fails.
		 *
		 * @internal
		 * @param RouteGroup $group Group to get the error document from.
		 * @param RouteRequest $request Request of the response.
		 * @param RouteResponse $response Response of the request.
		 * @param int $status HTTP status code.
		 */
		private function renderError(RouteGroup $group, RouteRequest $request, RouteResponse $response, int $status): void {
			$response->status = $status;
			$handler = $group->getErrorHandler($status);

			try {
				if ($handler !== null && self::applyResult($handler($request, $status), $response) === null)
					return;
			} catch (\Throwable $e) {
				$this->logException($e);
				$status = 500;
			}

			$response->merge(RouteResponse::text($status . ' ' . RouteResponse::getStatusText($status), $status));
		}

		/**
		 * Write the value that a handler returns into the response.
		 *
		 * @internal
		 * @param mixed $result Value that the handler returned.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null Error status code, or null if the response is complete.
		 * @throws \JsonException
		 */
		private static function applyResult(mixed $result, RouteResponse $response): ?int {
			if ($result === null)
				return null;

			if ($result instanceof RouteResponse) {
				$response->merge($result);
				return null;
			}

			if (\is_int($result)) {
				if ($result >= 400)
					return $result;

				$response->status = $result;
				return null;
			}

			if (\is_string($result) || $result instanceof \Stringable) {
				$response->setHeader('Content-Type', RouteResponse::CONTENT_TYPE_HTML);
				$response->body = (string) $result;
				return null;
			}

			$response->setHeader('Content-Type', RouteResponse::CONTENT_TYPE_JSON);
			$response->body = \json_encode($result, \JSON_THROW_ON_ERROR);
			return null;
		}

		/**
		 * Find the group with the longest prefix that contains a path.
		 *
		 * @internal
		 * @param string $path Request path.
		 * @return RouteGroup
		 */
		private function findGroup(string $path): RouteGroup {
			$found = $this;
			foreach ($this->groups as $group) {
				if ($group->contains($path) && \strlen($group->getPrefix()) > \strlen($found->getPrefix()))
					$found = $group;
			}

			return $found;
		}

		/**
		 * Log an exception with the error handler, or throw it again if the router has no error handler.
		 *
		 * @internal
		 * @param \Throwable $exception Exception to log.
		 * @throws \Throwable
		 */
		private function logException(\Throwable $exception): void {
			if ($this->errorHandler === null)
				throw $exception;

			$this->errorHandler->logException($exception);
		}

		/**
		 * @var Route|null
		 */
		private ?Route $fallback = null;
	}
