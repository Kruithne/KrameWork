<?php
	namespace KrameWork\Users;

	/**
	 * Enum RegisterStatus
	 * Status of a registration.
	 *
	 * @package KrameWork\Users
	 */
	enum RegisterStatus
	{
		case SUCCESS;
		case INVALID_EMAIL;
		case INVALID_PASSWORD;
		case EMAIL_IN_USE;
		case THROTTLED;
	}
