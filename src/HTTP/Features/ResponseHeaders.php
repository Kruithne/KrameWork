<?php
	namespace KrameWork\HTTP\Features;

	use KrameWork\HTTP\IHTTPHeader;
	use KrameWork\HTTP\IRouteFeature;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;

	require_once(__DIR__ . '/../IRouteFeature.php');

	/**
	 * Class ResponseHeaders
	 * Add headers to the response.
	 *
	 * @package KrameWork\HTTP\Features
	 */
	class ResponseHeaders implements IRouteFeature
	{
		/**
		 * ResponseHeaders constructor.
		 *
		 * @api __construct
		 * @param IHTTPHeader ...$headers Headers to add.
		 */
		public function __construct(IHTTPHeader ...$headers) {
			$this->headers = $headers;
		}

		/**
		 * Set the headers on the response.
		 *
		 * @api apply
		 * @param RouteRequest $request Request that matched the route.
		 * @param RouteResponse $response Response of the request.
		 * @return int|null
		 */
		public function apply(RouteRequest $request, RouteResponse $response): ?int {
			foreach ($this->headers as $header)
				$response->setHeader($header->getFieldName(), $header->getFieldValue());

			return null;
		}

		/**
		 * @var IHTTPHeader[]
		 */
		private array $headers;
	}
