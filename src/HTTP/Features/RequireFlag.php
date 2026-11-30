<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class RequireFlag
	 * Stop requests from user accounts that do not have a flag.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class RequireFlag implements IRouteFeature
	{
		/**
		 * RequireFlag constructor.
		 *
		 * @api __construct
		 * @param int $flag One of the UserAccountFlags constants, or a flag defined by the application.
		 */
		public function __construct(private int $flag) {}

		/**
		 * Return 401 if the request has no session, or 403 if the user account does not have the flag.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			$session = $request->getSession();
			if ($session === null)
				return 401;

			return $session->hasFlag($this->flag) ? null : 403;
		}
	}
