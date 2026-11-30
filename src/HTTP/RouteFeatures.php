<?php
	namespace KrameWork\HTTP;

	use KrameWork\HTTP\Features\ETag;
	use KrameWork\HTTP\Features\NoCache;
	use KrameWork\HTTP\Features\NoRobots;
	use KrameWork\HTTP\Features\RequireCSRF;
	use KrameWork\HTTP\Features\RequireFlag;
	use KrameWork\HTTP\Features\RequireLogin;
	use KrameWork\HTTP\Features\RequirePermission;
	use KrameWork\HTTP\Features\ResponseHeaders;

	require_once(__DIR__ . '/IRouteFeature.php');

	/**
	 * Trait RouteFeatures
	 * Methods to add features to a route or a route group.
	 *
	 * @package KrameWork\HTTP
	 */
	trait RouteFeatures
	{
		/**
		 * Add a feature.
		 *
		 * @api with
		 * @param IRouteFeature $feature Feature to add.
		 * @return static
		 */
		public function with(IRouteFeature $feature): static {
			$this->features[] = $feature;
			return $this;
		}

		/**
		 * Stop clients and proxies from storing the response.
		 *
		 * @api noCache
		 * @return static
		 */
		public function noCache(): static {
			require_once(__DIR__ . '/Features/NoCache.php');
			return $this->with(new NoCache());
		}

		/**
		 * Set an ETag header from a hash of the response body.
		 * The router returns 304 if the client sends the same ETag in If-None-Match.
		 *
		 * @api etag
		 * @return static
		 */
		public function etag(): static {
			require_once(__DIR__ . '/Features/ETag.php');
			return $this->with(new ETag());
		}

		/**
		 * Tell search engines not to index the response or follow its links.
		 *
		 * @api noRobots
		 * @return static
		 */
		public function noRobots(): static {
			require_once(__DIR__ . '/Features/NoRobots.php');
			return $this->with(new NoRobots());
		}

		/**
		 * Add headers to the response.
		 *
		 * @api headers
		 * @param IHTTPHeader ...$headers Headers to add.
		 * @return static
		 */
		public function headers(IHTTPHeader ...$headers): static {
			require_once(__DIR__ . '/Features/ResponseHeaders.php');
			return $this->with(new ResponseHeaders(...$headers));
		}

		/**
		 * Return 401 if the request has no session.
		 *
		 * @api requireLogin
		 * @return static
		 */
		public function requireLogin(): static {
			require_once(__DIR__ . '/Features/RequireLogin.php');
			return $this->with(new RequireLogin());
		}

		/**
		 * Return 401 if the request has no session, or 403 if the user account does not have the flag.
		 *
		 * @api requireFlag
		 * @param int $flag One of the UserAccountFlags constants, or a flag defined by the application.
		 * @return static
		 */
		public function requireFlag(int $flag): static {
			require_once(__DIR__ . '/Features/RequireFlag.php');
			return $this->with(new RequireFlag($flag));
		}

		/**
		 * Return 401 if the request has no session, or 403 if the user account does not have the permission.
		 *
		 * @api requirePermission
		 * @param int $permission Permission defined by the application.
		 * @return static
		 */
		public function requirePermission(int $permission): static {
			require_once(__DIR__ . '/Features/RequirePermission.php');
			return $this->with(new RequirePermission($permission));
		}

		/**
		 * Return 401 if the request has no session, or 403 if the CSRF token of the session is not sent.
		 *
		 * @api requireCSRF
		 * @return static
		 */
		public function requireCSRF(): static {
			require_once(__DIR__ . '/Features/RequireCSRF.php');
			return $this->with(new RequireCSRF());
		}

		/**
		 * @var IRouteFeature[]
		 */
		protected array $features = [];
	}
