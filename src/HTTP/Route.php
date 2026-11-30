<?php
	namespace KrameWork\HTTP;

	require_once(__DIR__ . '/RouteFeatures.php');

	/**
	 * Class Route
	 * A path, the methods it accepts and the handler that runs for it.
	 *
	 * @package KrameWork\HTTP
	 */
	class Route
	{
		use RouteFeatures;

		/**
		 * Route constructor.
		 *
		 * @api __construct
		 * @param string[] $methods Request methods that the route accepts.
		 * @param string $path Path of the route. Use ':name' for a parameter and a trailing '*' for the rest of the path.
		 * @param callable $handler Handler that gets the RouteRequest.
		 * @param RouteGroup $group Group that contains the route.
		 */
		public function __construct(array $methods, string $path, callable $handler, private RouteGroup $group) {
			$this->methods = \array_map('\strtoupper', $methods);
			$this->segments = self::split($path);
			$this->handler = \Closure::fromCallable($handler);
		}

		/**
		 * Match a path against the route.
		 * Returns null if the path does not match.
		 *
		 * @api match
		 * @param string $path Request path.
		 * @return array<string, string>|null Values of the route parameters, by name.
		 */
		public function match(string $path): ?array {
			$parts = self::split($path);
			$params = [];

			foreach ($this->segments as $i => $segment) {
				if ($segment === '*') {
					$params['*'] = \implode('/', \array_slice($parts, $i));
					return $params;
				}

				$part = $parts[$i] ?? null;
				if ($part === null)
					return null;

				if (\str_starts_with($segment, ':'))
					$params[\substr($segment, 1)] = $part;
				elseif ($segment !== $part)
					return null;
			}

			return \count($parts) === \count($this->segments) ? $params : null;
		}

		/**
		 * Check if the route accepts a request method. A route that accepts GET also accepts HEAD.
		 *
		 * @api allows
		 * @param string $method Request method.
		 * @return bool
		 */
		public function allows(string $method): bool {
			$method = \strtoupper($method);
			return \in_array($method, $this->methods, true) || ($method === 'HEAD' && \in_array('GET', $this->methods, true));
		}

		/**
		 * Get the request methods that the route accepts.
		 *
		 * @api getMethods
		 * @return string[]
		 */
		public function getMethods(): array {
			return $this->methods;
		}

		/**
		 * Get the group that contains the route.
		 *
		 * @api getGroup
		 * @return RouteGroup
		 */
		public function getGroup(): RouteGroup {
			return $this->group;
		}

		/**
		 * Get the features of the groups that contain the route, then the features of the route.
		 *
		 * @api getFeatures
		 * @return IRouteFeature[]
		 */
		public function getFeatures(): array {
			return [...$this->group->getFeatures(), ...$this->features];
		}

		/**
		 * Run the handler of the route.
		 *
		 * @api run
		 * @param RouteRequest $request Request that matched the route.
		 * @return mixed Value that the handler returns.
		 */
		public function run(RouteRequest $request): mixed {
			return ($this->handler)($request);
		}

		/**
		 * Decode a path and split it into segments. Empty, '.' and '..' segments are removed.
		 *
		 * @api split
		 * @param string $path Path to split.
		 * @return string[]
		 */
		public static function split(string $path): array {
			$segments = [];
			foreach (\explode('/', \rawurldecode($path)) as $segment) {
				if ($segment !== '' && $segment !== '.' && $segment !== '..')
					$segments[] = $segment;
			}

			return $segments;
		}

		/**
		 * @var string[]
		 */
		private array $methods;

		/**
		 * @var string[]
		 */
		private array $segments;

		/**
		 * @var \Closure
		 */
		private \Closure $handler;
	}
