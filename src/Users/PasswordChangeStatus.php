<?php
	namespace KrameWork\Users;

	/**
	 * Enum PasswordChangeStatus
	 * Status of a password change.
	 *
	 * @package KrameWork\Users
	 */
	enum PasswordChangeStatus
	{
		case SUCCESS;
		case NO_ACCOUNT;
		case OAUTH_ACCOUNT;
		case INVALID_PASSWORD;
		case INVALID_NEW_PASSWORD;
		case THROTTLED;
	}
