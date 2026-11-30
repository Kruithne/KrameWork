<?php
	namespace KrameWork\HTTP;

	/**
	 * Interface IRouteFeature
	 * A check or a change that a route applies before its handler runs.
	 *
	 * @package KrameWork\HTTP
	 */
	interface IRouteFeature
	{
		/**
		 * Apply the feature to a request.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null Status code to stop the request, or null to continue.
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int;
	}
