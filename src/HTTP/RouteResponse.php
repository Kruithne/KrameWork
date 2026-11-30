<?php
	namespace KrameWork\HTTP;

	/**
	 * Class RouteResponse
	 * Status, headers and body of a response from the router.
	 *
	 * @package KrameWork\HTTP
	 */
	class RouteResponse
	{
		const STATUS_TEXT = [
			200 => 'OK',
			201 => 'Created',
			202 => 'Accepted',
			204 => 'No Content',
			301 => 'Moved Permanently',
			302 => 'Found',
			303 => 'See Other',
			304 => 'Not Modified',
			307 => 'Temporary Redirect',
			308 => 'Permanent Redirect',
			400 => 'Bad Request',
			401 => 'Unauthorized',
			403 => 'Forbidden',
			404 => 'Not Found',
			405 => 'Method Not Allowed',
			409 => 'Conflict',
			410 => 'Gone',
			413 => 'Content Too Large',
			415 => 'Unsupported Media Type',
			422 => 'Unprocessable Content',
			429 => 'Too Many Requests',
			500 => 'Internal Server Error',
			501 => 'Not Implemented',
			502 => 'Bad Gateway',
			503 => 'Service Unavailable'
		];

		const CONTENT_TYPE_HTML = 'text/html; charset=utf-8';
		const CONTENT_TYPE_TEXT = 'text/plain; charset=utf-8';
		const CONTENT_TYPE_JSON = 'application/json';

		/**
		 * RouteResponse constructor.
		 *
		 * @api __construct
		 * @param int $status HTTP status code.
		 * @param string $body Body of the response.
		 * @param array<string, string> $headers Headers of the response, by name.
		 */
		public function __construct(public int $status = 200, public string $body = '', array $headers = []) {
			foreach ($headers as $name => $value)
				$this->setHeader($name, $value);
		}

		/**
		 * Create an HTML response.
		 *
		 * @api html
		 * @param string $body HTML body.
		 * @param int $status HTTP status code.
		 * @return RouteResponse
		 */
		public static function html(string $body, int $status = 200): RouteResponse {
			return new RouteResponse($status, $body, ['Content-Type' => self::CONTENT_TYPE_HTML]);
		}

		/**
		 * Create a plain text response.
		 *
		 * @api text
		 * @param string $body Text body.
		 * @param int $status HTTP status code.
		 * @return RouteResponse
		 */
		public static function text(string $body, int $status = 200): RouteResponse {
			return new RouteResponse($status, $body, ['Content-Type' => self::CONTENT_TYPE_TEXT]);
		}

		/**
		 * Create a JSON response.
		 *
		 * @api json
		 * @param mixed $data Data to encode as JSON.
		 * @param int $status HTTP status code.
		 * @return RouteResponse
		 * @throws \JsonException
		 */
		public static function json(mixed $data, int $status = 200): RouteResponse {
			return new RouteResponse($status, \json_encode($data, \JSON_THROW_ON_ERROR), ['Content-Type' => self::CONTENT_TYPE_JSON]);
		}

		/**
		 * Create a redirect response.
		 *
		 * @api redirect
		 * @param string $url URL to redirect to.
		 * @param int $status HTTP status code.
		 * @return RouteResponse
		 */
		public static function redirect(string $url, int $status = 302): RouteResponse {
			return new RouteResponse($status, '', ['Location' => $url]);
		}

		/**
		 * Get the reason phrase of a status code.
		 * Returns an empty string for an unknown status code.
		 *
		 * @api getStatusText
		 * @param int $status HTTP status code.
		 * @return string
		 */
		public static function getStatusText(int $status): string {
			return self::STATUS_TEXT[$status] ?? '';
		}

		/**
		 * Set a header. This replaces a header with the same name, regardless of case.
		 *
		 * @api setHeader
		 * @param string $name Name of the header.
		 * @param string $value Value of the header.
		 */
		public function setHeader(string $name, string $value): void {
			$this->removeHeader($name);
			$this->headers[$name] = $value;
		}

		/**
		 * Get the value of a header. The name is not case-sensitive.
		 * Returns null if the header is not set.
		 *
		 * @api getHeader
		 * @param string $name Name of the header.
		 * @return string|null
		 */
		public function getHeader(string $name): ?string {
			foreach ($this->headers as $key => $value) {
				if (\strcasecmp($key, $name) === 0)
					return $value;
			}

			return null;
		}

		/**
		 * Remove a header. The name is not case-sensitive.
		 *
		 * @api removeHeader
		 * @param string $name Name of the header.
		 */
		public function removeHeader(string $name): void {
			foreach (\array_keys($this->headers) as $key) {
				if (\strcasecmp($key, $name) === 0)
					unset($this->headers[$key]);
			}
		}

		/**
		 * Get all headers, by name.
		 *
		 * @api getHeaders
		 * @return array<string, string>
		 */
		public function getHeaders(): array {
			return $this->headers;
		}

		/**
		 * Copy the status, body and headers of another response into this response.
		 * Headers of the other response replace headers with the same name.
		 *
		 * @api merge
		 * @param RouteResponse $response Response to copy from.
		 */
		public function merge(RouteResponse $response): void {
			$this->status = $response->status;
			$this->body = $response->body;

			foreach ($response->getHeaders() as $name => $value)
				$this->setHeader($name, $value);
		}

		/**
		 * Send the status, headers and body to the client.
		 *
		 * @api send
		 */
		public function send(): void {
			\http_response_code($this->status);
			foreach ($this->headers as $name => $value)
				\header($name . ': ' . $value);

			echo $this->body;
		}

		/**
		 * @var array<string, string>
		 */
		private array $headers = [];
	}
