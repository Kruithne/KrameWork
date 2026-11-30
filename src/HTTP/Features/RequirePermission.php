<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class RequirePermission
	 * Stop requests from user accounts that do not have a permission.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class RequirePermission implements IRouteFeature
	{
		/**
		 * RequirePermission constructor.
		 *
		 * @api __construct
		 * @param int $permission Permission defined by the application.
		 */
		public function __construct(private int $permission) {}

		/**
		 * Return 401 if the request has no session, or 403 if the user account does not have the permission.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 * @throws \LogicException
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			$session = $request->getSession();
			if ($session === null)
				return 401;

			return $request->getUsers()->hasPermission($session->userID, $this->permission) ? null : 403;
		}
	}
