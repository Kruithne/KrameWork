<?php
	use KrameWork\Users\UserSession;

	require_once(__DIR__ . '/../src/Users/UserSession.php');

	class UserSessionTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that the CSRF check accepts the token of the same session and rejects the token of a different session.
		 */
		public function testCSRFTokenIsBoundToSession() {
			$session = new UserSession(\bin2hex(\random_bytes(32)), 1, 0, \time());
			$other = new UserSession(\bin2hex(\random_bytes(32)), 1, 0, \time());

			$this->assertTrue($session->checkCSRFToken($session->getCSRFToken()));
			$this->assertFalse($session->checkCSRFToken($other->getCSRFToken()));
		}
	}
