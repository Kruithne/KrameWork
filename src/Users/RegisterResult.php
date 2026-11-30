<?php
	namespace KrameWork\Users;

	require_once(__DIR__ . '/RegisterStatus.php');

	/**
	 * Class RegisterResult
	 * Result of a registration.
	 *
	 * @package KrameWork\Users
	 */
	class RegisterResult
	{
		/**
		 * RegisterResult constructor.
		 *
		 * @api __construct
		 * @param RegisterStatus $status Status of the registration.
		 * @param int|null $userID ID of the new user account. Null if the status is not SUCCESS.
		 */
		public function __construct(public readonly RegisterStatus $status, public readonly ?int $userID = null) {}
	}
