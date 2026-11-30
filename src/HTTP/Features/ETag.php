<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteResponseFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteResponseFeature.php');

	/**
	 * Class ETag
	 * Set an ETag header from a hash of the response body.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class ETag implements IRouteResponseFeature
	{
		/**
		 * Do nothing before the handler runs.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			return null;
		}

		/**
		 * Set the ETag header of a 200 response to a hash of its body.
		 * Does nothing if the handler set an ETag header.
		 *
		 * @api finish
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response from the handler.
		 */
		public function finish(RouteRequest $request, RouteResponse $response): void {
			if ($response->status === 200 && $response->getHeader('ETag') === null)
				$response->setHeader('ETag', '"' . \hash('xxh128', $response->body) . '"');
		}
	}
