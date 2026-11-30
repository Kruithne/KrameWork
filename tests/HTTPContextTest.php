<?php
	use KrameWork\HTTP\CookieSameSite;
	use KrameWork\HTTP\HTTPContext;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\Attributes\RunInSeparateProcess;
	require_once(__DIR__ . "/../src/HTTP/HTTPContext.php");

	class HTTPContextTest extends PHPUnit\Framework\TestCase
	{
		protected function setUp(): void {
			HTTPContext::reset();
		}

		/**
		 * Test HTTPContext->getContentLength().
		 */
		public function testContentLength() {
			// Setup
			$CONTENT_LENGTH = "CONTENT_LENGTH";
			$orig = $_SERVER[$CONTENT_LENGTH] ?? null;
			$_SERVER[$CONTENT_LENGTH] = 52823;

			// Testing
			$length = HTTPContext::getContentLength();

			$this->assertTrue(is_int($length), "Length is not an integer.");
			$this->assertEquals(52823, $length, "Length was an unexpected value.");

			// Default return value.
			$_SERVER[$CONTENT_LENGTH] = null;
			$this->assertEquals(0, HTTPContext::getContentLength());

			// Cleanup
			$_SERVER[$CONTENT_LENGTH] = $orig;
		}

		/**
		 * Test HTTPContext->getContentLength() returns 0 without a warning when the header is missing.
		 */
		public function testContentLengthMissing() {
			// Setup
			$CONTENT_LENGTH = "CONTENT_LENGTH";
			$orig = $_SERVER[$CONTENT_LENGTH] ?? null;
			unset($_SERVER[$CONTENT_LENGTH]);

			// Testing
			$this->assertEquals(0, HTTPContext::getContentLength());

			// Cleanup
			$_SERVER[$CONTENT_LENGTH] = $orig;
		}

		/**
		 * Test HTTPContext->getUserAgent().
		 */
		public function testUserAgent() {
			// Setup
			$HTTP_USER_AGENT = "HTTP_USER_AGENT";
			$userAgent = "Mozilla/5.0 (Windows NT 6.1; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/55.0.2883.87 Safari/537.36";
			$orig = $_SERVER[$HTTP_USER_AGENT] ?? null;
			$_SERVER[$HTTP_USER_AGENT] = $userAgent;

			// Testing
			$this->assertEquals($userAgent, HTTPContext::getUserAgent());

			// Default return value.
			$_SERVER[$HTTP_USER_AGENT] = null;
			$this->assertEquals("Unknown", HTTPContext::getUserAgent());

			// Cleanup
			$_SERVER[$HTTP_USER_AGENT] = $orig;
		}

		/**
		 * Test HTTPContext->getUserAgent() returns the default when the $_SERVER value is not a string.
		 */
		public function testUserAgentNotString() {
			// Setup
			$HTTP_USER_AGENT = "HTTP_USER_AGENT";
			$orig = $_SERVER[$HTTP_USER_AGENT] ?? null;
			$_SERVER[$HTTP_USER_AGENT] = ['Mozilla/5.0'];

			// Testing
			$this->assertEquals("Unknown", HTTPContext::getUserAgent());

			// Cleanup
			$_SERVER[$HTTP_USER_AGENT] = $orig;
		}

		/**
		 * Test HTTPContext->getContentType().
		 */
		public function testContentType() {
			// Setup
			$CONTENT_TYPE = "CONTENT_TYPE";
			$orig = $_SERVER[$CONTENT_TYPE] ?? null;

			$contentTypes = [
				"multipart/form-data" => "multipart/form-data; boundary=----WebKitFormBoundaryTvTAwcMPGO12XtFA",
				"text/plain" => "text/plain",
				"application/x-www-form-urlencoded" => "application/x-www-form-urlencoded;parameters"
			];

			// Testing
			foreach ($contentTypes as $expected => $testValue) {
				$_SERVER[$CONTENT_TYPE] = $testValue;

				$this->assertEquals(HTTPContext::getContentType(true), $testValue);
				$this->assertEquals(HTTPContext::getContentType(false), $expected);
			}

			// Default return value.
			$_SERVER[$CONTENT_TYPE] = null;
			$this->assertEquals("text/plain", HTTPContext::getContentType());

			// Cleanup
			$_SERVER[$CONTENT_TYPE] = $orig;
		}

		/**
		 * Test HTTPContext->getReferer().
		 */
		public function testReferer() {
			// Setup
			$HTTP_REFERER = "HTTP_REFERER";
			$ref = "https://www.google.co.uk/search?q=awesome+frameworks&oq=awesome+frameworks&sourceid=chrome&ie=UTF-8";
			$orig = $_SERVER[$HTTP_REFERER] ?? null;
			$_SERVER[$HTTP_REFERER] = $ref;

			// Testing
			$this->assertEquals($ref, HTTPContext::getReferrer());

			// Default return value.
			$_SERVER[$HTTP_REFERER] = null;
			$this->assertEquals("", HTTPContext::getReferrer());

			// Cleanup
			$_SERVER[$HTTP_REFERER] = $orig;
		}

		/**
		 * Test HTTPContext->getRemoteAddress().
		 */
		public function testRemoteAddress() {
			// Setup
			$REMOTE_ADDR = "REMOTE_ADDR";
			$orig = $_SERVER[$REMOTE_ADDR] ?? null;
			$_SERVER[$REMOTE_ADDR] = "127.0.0.1";

			// Testing
			$this->assertEquals("127.0.0.1", HTTPContext::getRemoteAddress());

			// Default return value.
			$_SERVER[$REMOTE_ADDR] = null;
			$this->assertEquals("", HTTPContext::getRemoteAddress());

			// Cleanup
			$_SERVER[$REMOTE_ADDR] = $orig;
		}

		/**
		 * Test HTTPContext->getRequestURI().
		 */
		public function testRequestURI() {
			// Setup
			$uri = "/status/example/post_test.php?test[]=1&test[]=2";
			$REQUEST_URI = "REQUEST_URI";
			$orig = $_SERVER[$REQUEST_URI] ?? null;
			$_SERVER[$REQUEST_URI] = $uri;

			// Testing
			$this->assertEquals($uri, HTTPContext::getRequestURI());

			// Default return value.
			$_SERVER[$REQUEST_URI] = null;
			$this->assertEquals("", HTTPContext::getRequestURI());

			// Cleanup
			$_SERVER[$REQUEST_URI] = $orig;
		}

		/**
		 * Test HTTPContext->getRequestMethod().
		 */
		public function testRequestMethod() {
			// Setup
			$REQUEST_METHOD = "REQUEST_METHOD";
			$orig = $_SERVER[$REQUEST_METHOD] ?? null;
			$_SERVER[$REQUEST_METHOD] = "CONNECT";

			// Testing
			$this->assertEquals("CONNECT", HTTPContext::getRequestMethod());

			// Default return value.
			$_SERVER[$REQUEST_METHOD] = null;
			$this->assertEquals("GET", HTTPContext::getRequestMethod());

			// Cleanup
			$_SERVER[$REQUEST_METHOD] = $orig;
		}

		/**
		 * Test HTTPContext->getQueryString().
		 */
		public function testQueryString() {
			// Setup
			$queryString = "test[]=1&test[]=2&thing=stuff";
			$QUERY_STRING = "QUERY_STRING";
			$orig = $_SERVER[$QUERY_STRING] ?? null;
			$_SERVER[$QUERY_STRING] = $queryString;

			// Testing
			$this->assertEquals($queryString, HTTPContext::getQueryString());

			// Default return value
			$_SERVER[$QUERY_STRING] = null;
			$this->assertEquals("", HTTPContext::getQueryString());

			// Cleanup
			$_SERVER[$QUERY_STRING] = $orig;
		}

		/**
		 * Test HTTPContext->getQueryDataValue().
		 */
		public function testQueryData() {
			// Setup
			$QUERY_STRING = "QUERY_STRING";
			$orig = $_SERVER[$QUERY_STRING] ?? null;
			$_SERVER[$QUERY_STRING] = "test[]=1&test[]=2&thing=stuff";

			// Testing
			$test = HTTPContext::getQueryDataValue("test");

			$this->assertTrue(is_array($test), "\$test is not an array.");
			$this->assertEquals(2, count($test), "\$test is not expected size.");
			$this->assertEquals("stuff", HTTPContext::getQueryDataValue("thing"));

			// Cache holds until reset.
			$_SERVER[$QUERY_STRING] = "thing=other";
			$this->assertEquals("stuff", HTTPContext::getQueryDataValue("thing"));

			HTTPContext::reset();
			$this->assertEquals("other", HTTPContext::getQueryDataValue("thing"));
			$this->assertNull(HTTPContext::getQueryDataValue("test"));

			// Cleanup
			$_SERVER[$QUERY_STRING] = $orig;
		}

		/**
		 * Test HTTPContext->getQueryDataValues().
		 */
		public function testQueryDataMultiple() {
			// Setup
			$QUERY_STRING = "QUERY_STRING";
			$orig = $_SERVER[$QUERY_STRING] ?? null;
			$_SERVER[$QUERY_STRING] = "items[]=a&items[]=b&items[]=c&name=value";

			// Testing
			list($items, $name) = HTTPContext::getQueryDataValues("items", "name");

			$this->assertTrue(is_array($items), "\$items is not an array.");
			$this->assertEquals(3, count($items), "\$items is not expected size.");
			$this->assertEquals("value", $name);

			// Cleanup
			$_SERVER[$QUERY_STRING] = $orig;
		}

		/**
		 * Test HTTPContext->hasFiles() and HTTPContext->getFiles().
		 */
		public function testFileAccess() {
			// Setup
			$orig = $_FILES;
			$_FILES = [ // Emulation of a possible array file upload (with one uncaught failure).
				"test" => [
					"name" => [
						"(15)_Twitter_-_Google_Chrome_2016-07-27_17-51-04.png",
						"2015-11-01_21-15-13.png",
						"this-file_does_not.exist"
					],
					"type" => ["image/png", "image/png", "text/plain"],
					"tmp_name" => [
						__DIR__ . "/resources/HTTPContextTest/tmp/phpKpG7lj",
						__DIR__ . "/resources/HTTPContextTest/tmp/phpbF6s1h",
						__DIR__ . "/resources/HTTPContextTest/tmp/phpn3jDjf"
					],
					"error" => [0, 0, UPLOAD_ERR_NO_FILE],
					"size" => [87781, 117552, 373623]
				]
			];

			// Testing
			$this->assertFalse(HTTPContext::hasFile("doesNotExist"), "Context claims non-existing file exists.");
			$this->assertTrue(HTTPContext::hasFile("test"), "Context claims existing file does not exist.");

			// Test Wrappers.
			$testFiles = HTTPContext::getFiles("test", true);
			$this->assertTrue(is_array($testFiles), "Context did not return array as expected.");
			$this->assertCount(3, $testFiles, "Context did not return correct amount of files.");

			foreach ($testFiles as $file) {
				$this->assertInstanceOf("KrameWork\\Storage\\UploadedFile", $file, "File was not wrapped.");

				if ($file->getErrorCode() != UPLOAD_ERR_OK)
					$this->assertFalse($file->isValid(), "File should be invalid when an error occurs.");
				else
					$this->assertTrue($file->isValid(), "File was expected to be valid.");
			}

			// Test Without Wrappers.
			$testFiles = HTTPContext::getFiles("test", false);
			$this->assertTrue(is_array($testFiles), "Context did not return array as expected.");
			$this->assertCount(3, $testFiles, "Context did not return correct amount of files.");

			// Cleanup
			$_FILES = $orig;
		}

		/**
		 * Test that HTTPContext->getFiles() returns a single-file upload (non-array input) as one file.
		 */
		public function testSingleFileAccess() {
			$orig = $_FILES;
			$_FILES = [
				"test" => [
					"name" => "2015-11-01_21-15-13.png",
					"type" => "image/png",
					"tmp_name" => __DIR__ . "/resources/HTTPContextTest/tmp/phpbF6s1h",
					"error" => 0,
					"size" => 117552
				]
			];

			$testFiles = HTTPContext::getFiles("test", true);
			$this->assertCount(1, $testFiles, "Context did not return the single uploaded file.");
			$this->assertTrue($testFiles[0]->isValid(), "Single uploaded file was expected to be valid.");

			$_FILES = $orig;
		}

		/**
		 * Test that HTTPContext->getFiles() skips wrapped entries that have a malformed value.
		 */
		public function testMalformedFileSkipped() {
			$orig = $_FILES;
			$_FILES = [
				"test" => [
					"name" => ["valid.png", "malformed.png"],
					"type" => ["image/png", "image/png"],
					"tmp_name" => [__DIR__ . "/resources/HTTPContextTest/tmp/phpbF6s1h", ["nested"]],
					"error" => [0, 0],
					"size" => [117552, 117552]
				]
			];

			$testFiles = HTTPContext::getFiles("test", true);
			$this->assertCount(1, $testFiles, "Context did not skip the malformed file.");

			$_FILES = $orig;
		}

		/**
		 * Test that HTTPContext->getRequestHeader() returns null when the $_SERVER value is not a string.
		 */
		public function testRequestHeaderNotString() {
			// Setup
			$HTTP_X_TEST = "HTTP_X_TEST";
			$orig = $_SERVER[$HTTP_X_TEST] ?? null;
			$_SERVER[$HTTP_X_TEST] = ['value'];

			// Testing
			$this->assertNull(HTTPContext::getRequestHeader('X-Test'));

			// Cleanup
			$_SERVER[$HTTP_X_TEST] = $orig;
		}

		/**
		 * Test that HTTPContext->getCookie() returns null when the cookie is an array.
		 */
		public function testCookieArrayIsNull() {
			$_COOKIE = ['test' => ['value']];
			$this->assertNull(HTTPContext::getCookie('test'));
			$_COOKIE = [];
		}

		/**
		 * Test that HTTPContext->setCookie() rejects SameSite=None without the Secure flag.
		 */
		public function testSameSiteNoneRequiresSecure() {
			$this->expectException(\InvalidArgumentException::class);
			HTTPContext::setCookie('test', 'value', secure: false, sameSite: CookieSameSite::NONE);
		}

		/**
		 * Provide cookie settings that break the rules of the __Host- prefix.
		 * @return array<string, array{string, string, bool}>
		 */
		public static function invalidHostCookieProvider(): array {
			return [
				'not secure' => ['/', '', false],
				'path' => ['/account', '', true],
				'domain' => ['/', 'example.com', true]
			];
		}

		/**
		 * Test that HTTPContext->setCookie() rejects a __Host- cookie that is not Secure, has a path other than '/' or has a domain.
		 */
		#[DataProvider('invalidHostCookieProvider')]
		public function testHostPrefixRules(string $path, string $domain, bool $secure) {
			$this->expectException(\InvalidArgumentException::class);
			HTTPContext::setCookie('__Host-test', 'value', path: $path, domain: $domain, secure: $secure);
		}

		/**
		 * Test that HTTPContext->setCookie() rejects a __Secure- cookie that is not Secure.
		 */
		public function testSecurePrefixRequiresSecure() {
			$this->expectException(\InvalidArgumentException::class);
			HTTPContext::setCookie('__Secure-test', 'value', secure: false);
		}

		/**
		 * Test that HTTPContext->getCookie() returns the value that setCookie() set in the same request.
		 */
		#[RunInSeparateProcess]
		public function testSetCookieUpdatesRequest() {
			HTTPContext::setCookie('test', 'value');
			$this->assertSame('value', HTTPContext::getCookie('test'));
		}

		/**
		 * Test that HTTPContext->getCookie() returns null after deleteCookie() in the same request.
		 */
		#[RunInSeparateProcess]
		public function testDeleteCookieUpdatesRequest() {
			$_COOKIE['test'] = 'value';
			HTTPContext::deleteCookie('test');
			$this->assertNull(HTTPContext::getCookie('test'));
		}
}
