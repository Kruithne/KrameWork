<?php
	use KrameWork\Runtime\ErrorHandler;

	require_once(__DIR__ . '/../src/Runtime/ErrorHandler.php');

	class ErrorHandlerTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that deactivate() removes the error handler from the stack, so one restore_error_handler() call reaches the handler set before it.
		 */
		public function testDeactivateRestoresErrorHandlerStack() {
			$before = self::getErrorHandler();
			$marker = fn() => false;
			set_error_handler($marker);

			(new ErrorHandler())->deactivate();
			$this->assertSame($marker, self::getErrorHandler());

			restore_error_handler();
			$this->assertSame($before, self::getErrorHandler());
		}

		/**
		 * Test that deactivate() removes the exception handler from the stack, so one restore_exception_handler() call reaches the handler set before it.
		 */
		public function testDeactivateRestoresExceptionHandlerStack() {
			$before = self::getExceptionHandler();
			$marker = fn() => null;
			set_exception_handler($marker);

			(new ErrorHandler())->deactivate();
			$this->assertSame($marker, self::getExceptionHandler());

			restore_exception_handler();
			$this->assertSame($before, self::getExceptionHandler());
		}

		private static function getErrorHandler(): mixed {
			$handler = set_error_handler(null);
			restore_error_handler();
			return $handler;
		}

		private static function getExceptionHandler(): mixed {
			$handler = set_exception_handler(null);
			restore_exception_handler();
			return $handler;
		}
	}
