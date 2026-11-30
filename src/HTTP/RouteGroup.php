<?php
	namespace KrameWork\HTTP;

	use KrameWork\MVC\Template;

	require_once(__DIR__ . '/Route.php');
	require_once(__DIR__ . '/RouteFeatures.php');
	require_once(__DIR__ . '/RouteRequest.php');
	require_once(__DIR__ . '/RouteResponse.php');

	/**
	 * Class RouteGroup
	 * Routes with a shared path prefix, shared features and shared error documents.
	 *
	 * @package KrameWork\HTTP
	 */
	class RouteGroup
	{
		use RouteFeatures;

		/**
		 * RouteGroup constructor.
		 *
		 * @api __construct
		 * @param Router $router Router that contains the group.
		 * @param string $prefix Path prefix of the group, for example '/admin'.
		 * @param RouteGroup|null $parent Group that contains this group.
		 */
		public function __construct(protected Router $router, string $prefix = '', private ?RouteGroup $parent = null) {
			$this->prefix = \rtrim($prefix, '/');
		}

		/**
		 * Add a route for GET requests. The route also accepts HEAD requests.
		 *
		 * @api get
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function get(string $path, callable $handler): Route {
			return $this->route('GET', $path, $handler);
		}

		/**
		 * Add a route for POST requests.
		 *
		 * @api post
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function post(string $path, callable $handler): Route {
			return $this->route('POST', $path, $handler);
		}

		/**
		 * Add a route for PUT requests.
		 *
		 * @api put
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function put(string $path, callable $handler): Route {
			return $this->route('PUT', $path, $handler);
		}

		/**
		 * Add a route for PATCH requests.
		 *
		 * @api patch
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function patch(string $path, callable $handler): Route {
			return $this->route('PATCH', $path, $handler);
		}

		/**
		 * Add a route for DELETE requests.
		 *
		 * @api delete
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function delete(string $path, callable $handler): Route {
			return $this->route('DELETE', $path, $handler);
		}

		/**
		 * Add a route for one or more request methods.
		 *
		 * @api route
		 * @param string|string[] $methods Request method, or a list of request methods.
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @return Route
		 */
		public function route(string|array $methods, string $path, callable $handler): Route {
			$route = new Route((array) $methods, $this->prefix . $path, $handler, $this);
			$this->router->routes[] = $route;
			return $route;
		}

		/**
		 * Add a route for a JSON API endpoint.
		 * For methods other than GET and HEAD, the route returns 415 if the content type is not application/json,
		 * and 400 if the body is not a JSON object. Use RouteRequest::getJSON() in the handler to get the body.
		 *
		 * @api json
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @param string|string[] $methods Request method, or a list of request methods.
		 * @return Route
		 */
		public function json(string $path, callable $handler, string|array $methods = 'POST'): Route {
			return $this->route($methods, $path, function (RouteRequest $request) use ($handler): mixed {
				if ($request->method !== 'GET' && $request->method !== 'HEAD') {
					if (!$request->isJSON())
						return 415;

					try {
						$request->getJSON();
					} catch (InvalidRequestTypeException $e) {
						return 400;
					}
				}

				return $handler($request);
			});
		}

		/**
		 * Add a POST route for signed webhook deliveries.
		 * The route returns 401 if the signature is not valid, and 400 if the payload is not valid.
		 *
		 * @api webhook
		 * @param string $path Path of the route, after the prefix of the group.
		 * @param Webhook $webhook Webhook that verifies and decodes the deliveries.
		 * @param callable $handler Handler that gets the RouteRequest and the decoded payload object.
		 * @return Route
		 */
		public function webhook(string $path, Webhook $webhook, callable $handler): Route {
			return $this->post($path, function (RouteRequest $request) use ($webhook, $handler): mixed {
				$signature = $request->getHeader($webhook->getSignatureHeader());
				if (!$webhook->verify($request->getBody(), $signature))
					return 401;

				try {
					$payload = $webhook->parse($request->getBody(), $signature, $request->getContentType());
				} catch (WebhookException $e) {
					return 400;
				}

				return $handler($request, $payload);
			});
		}

		/**
		 * Add a group inside this group. The new group gets the features and error documents of this group.
		 *
		 * @api group
		 * @param string $prefix Path prefix, after the prefix of this group.
		 * @return RouteGroup
		 */
		public function group(string $prefix): RouteGroup {
			$group = new RouteGroup($this->router, $this->prefix . $prefix, $this);
			$this->router->groups[] = $group;
			return $group;
		}

		/**
		 * Set the error document for a status code.
		 *
		 * @api error
		 * @param int $status HTTP status code.
		 * @param callable $handler Handler that gets the RouteRequest and the status code.
		 * @return static
		 */
		public function error(int $status, callable $handler): static {
			$this->errors[$status] = \Closure::fromCallable($handler);
			return $this;
		}

		/**
		 * Set the error document for all status codes that have no error document of their own.
		 *
		 * @api defaultError
		 * @param callable $handler Handler that gets the RouteRequest and the status code.
		 * @return static
		 */
		public function defaultError(callable $handler): static {
			$this->defaultError = \Closure::fromCallable($handler);
			return $this;
		}

		/**
		 * Use a template as the default error document. The template gets $code and $text.
		 *
		 * @api errorTemplate
		 * @param string $file Path to the template file.
		 * @return static
		 */
		public function errorTemplate(string $file): static {
			require_once(__DIR__ . '/../MVC/Template.php');

			return $this->defaultError(function (RouteRequest $request, int $status) use ($file): Template {
				$template = new Template($file);
				$template->code = $status;
				$template->text = RouteResponse::getStatusText($status);
				return $template;
			});
		}

		/**
		 * Use a JSON object with 'status' and 'error' as the default error document.
		 *
		 * @api jsonErrors
		 * @return static
		 */
		public function jsonErrors(): static {
			return $this->defaultError(function (RouteRequest $request, int $status): RouteResponse {
				return RouteResponse::json(['status' => $status, 'error' => RouteResponse::getStatusText($status)], $status);
			});
		}

		/**
		 * Get the error document handler for a status code.
		 * Checks this group first, then the groups that contain it.
		 * Returns null if no group has an error document for the status code.
		 *
		 * @api getErrorHandler
		 * @param int $status HTTP status code.
		 * @return \Closure|null
		 */
		public function getErrorHandler(int $status): ?\Closure {
			return $this->errors[$status] ?? $this->defaultError ?? $this->parent?->getErrorHandler($status);
		}

		/**
		 * Get the features of the groups that contain this group, then the features of this group.
		 *
		 * @api getFeatures
		 * @return IRouteFeature[]
		 */
		public function getFeatures(): array {
			return [...($this->parent?->getFeatures() ?? []), ...$this->features];
		}

		/**
		 * Get the path prefix of the group.
		 *
		 * @api getPrefix
		 * @return string
		 */
		public function getPrefix(): string {
			return $this->prefix;
		}

		/**
		 * Check if a path is inside the prefix of the group.
		 *
		 * @api contains
		 * @param string $path Request path.
		 * @return bool
		 */
		public function contains(string $path): bool {
			$prefix = Route::split($this->prefix);
			return \array_slice(Route::split($path), 0, \count($prefix)) === $prefix;
		}

		/**
		 * @var string
		 */
		private string $prefix;

		/**
		 * @var array<int, \Closure>
		 */
		private array $errors = [];

		/**
		 * @var \Closure|null
		 */
		private ?\Closure $defaultError = null;

		/**
		 * Routes of the router, in the order they were added.
		 * @var Route[]
		 */
		protected array $routes = [];

		/**
		 * Groups of the router, in the order they were added.
		 * @var RouteGroup[]
		 */
		protected array $groups = [];
	}
