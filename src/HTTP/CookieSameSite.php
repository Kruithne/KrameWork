<?php
	namespace KrameWork\HTTP;

	/**
	 * Enum CookieSameSite
	 * SameSite value of a cookie. The value tells the browser when to send the cookie with a cross-site request.
	 *
	 * @package KrameWork\HTTP
	 */
	enum CookieSameSite: string
	{
		case STRICT = 'Strict';
		case LAX = 'Lax';
		case NONE = 'None';
	}
