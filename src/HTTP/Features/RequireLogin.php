<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class RequireLogin
	 * Stop requests that have no session.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class RequireLogin implements IRouteFeature
	{
		/**
		 * Return 401 if the request has no session.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			return $request->getSession() === null ? 401 : null;
		}
	}
