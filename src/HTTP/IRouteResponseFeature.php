<?php
	namespace KrameWork\HTTP;

	require_once(__DIR__ . '/IRouteFeature.php');

	/**
	 * Interface IRouteResponseFeature
	 * A route feature that also changes the response after the handler runs.
	 *
	 * @package KrameWork\HTTP
	 */
	interface IRouteResponseFeature extends IRouteFeature
	{
		/**
		 * Change the response after the handler runs.
		 * The router does not call this if the request stops with an error status.
		 *
		 * @api finish
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response from the handler.
		 */
		public function finish(RouteRequest $request, RouteResponse $response): void;
	}
