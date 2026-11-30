<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class NoCache
	 * Stop clients and proxies from storing the response.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class NoCache implements IRouteFeature
	{
		/**
		 * Set the Cache-Control header to no-store.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			$response->setHeader('Cache-Control', 'no-store');
			return null;
		}
	}
