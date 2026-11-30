<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class RequireCSRF
	 * Stop requests that do not send the CSRF token of the session.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class RequireCSRF implements IRouteFeature
	{
		const HEADER = 'X-CSRF-Token';
		const FORM_FIELD = 'csrf_token';

		/**
		 * Return 401 if the request has no session, or 403 if the token is missing or not correct.
		 * Reads the token from the X-CSRF-Token header, or else from the csrf_token form field.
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

			$token = $request->getHeader(self::HEADER) ?? $request->getFormData()[self::FORM_FIELD] ?? null;
			if (!\is_string($token) || !$session->checkCSRFToken($token))
				return 403;

			return null;
		}
	}
