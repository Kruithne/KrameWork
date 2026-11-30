<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class NoRobots
	 * Tell search engines not to index the response or follow its links.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class NoRobots implements IRouteFeature
	{
		/**
		 * Set the X-Robots-Tag header to noindex, nofollow.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			$response->setHeader('X-Robots-Tag', 'noindex, nofollow');
			return null;
		}
	}
