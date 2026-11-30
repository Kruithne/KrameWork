<?php
	use KrameWork\Utils\Env;
	require_once(__DIR__ . '/../src/Utils/Env.php');

	class EnvTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * @var string[]
		 */
		private array $files = [];

		/**
		 * Remove the environment files made by the test.
		 */
		protected function tearDown(): void {
			foreach ($this->files as $file)
				@unlink($file);
		}

		/**
		 * Test that load() returns false for a file that does not exist.
		 */
		public function testLoadMissingFile() {
			$this->assertFalse(Env::load(sys_get_temp_dir() . '/kw_env_missing_' . uniqid()));
		}

		/**
		 * Test that get() returns a value loaded from a file.
		 */
		public function testGetLoadedValue() {
			$this->assertTrue(Env::load($this->writeEnv("ENV_TEST_BASIC=secret\n")));
			$this->assertEquals('secret', Env::get('ENV_TEST_BASIC'));
		}

		/**
		 * Test that get() returns the default for a key that is not loaded.
		 */
		public function testGetDefault() {
			$this->assertNull(Env::get('ENV_TEST_UNKNOWN'));
			$this->assertEquals('fallback', Env::get('ENV_TEST_UNKNOWN', 'fallback'));
		}

		/**
		 * Test that comments, blank lines and the export prefix are handled.
		 */
		public function testLoadSkipsCommentsAndExport() {
			Env::load($this->writeEnv("# comment\n\nexport ENV_TEST_EXPORT=yes\r\n#ENV_TEST_COMMENTED=1\n"));

			$this->assertEquals('yes', Env::get('ENV_TEST_EXPORT'));
			$this->assertNull(Env::get('ENV_TEST_COMMENTED'));
			$this->assertNull(Env::get('export ENV_TEST_EXPORT'));
		}

		/**
		 * Test that matching quotes are removed and special characters are kept.
		 */
		public function testLoadQuotedValues() {
			Env::load($this->writeEnv("ENV_TEST_DOUBLE=\"a # b\"\nENV_TEST_SINGLE='c=d'\nENV_TEST_RAW=e!(f)|&{g}\nENV_TEST_MISMATCH=\"h'\n"));

			$this->assertEquals('a # b', Env::get('ENV_TEST_DOUBLE'));
			$this->assertEquals('c=d', Env::get('ENV_TEST_SINGLE'));
			$this->assertEquals('e!(f)|&{g}', Env::get('ENV_TEST_RAW'));
			$this->assertEquals('"h\'', Env::get('ENV_TEST_MISMATCH'));
		}

		/**
		 * Test that an inline comment after a value is removed, and a hash inside a value is kept.
		 */
		public function testLoadInlineComments() {
			Env::load($this->writeEnv("ENV_TEST_INLINE=value # note\nENV_TEST_TAB=value\t# note\nENV_TEST_HASH=a#b\nENV_TEST_QUOTED=\"a # b\" # note\nENV_TEST_EMPTY= # note\n"));

			$this->assertEquals('value', Env::get('ENV_TEST_INLINE'));
			$this->assertEquals('value', Env::get('ENV_TEST_TAB'));
			$this->assertEquals('a#b', Env::get('ENV_TEST_HASH'));
			$this->assertEquals('a # b', Env::get('ENV_TEST_QUOTED'));
			$this->assertEquals('', Env::get('ENV_TEST_EMPTY'));
		}

		/**
		 * Test that values from a later file replace values from an earlier file.
		 */
		public function testLaterFileReplacesValues() {
			Env::load($this->writeEnv("ENV_TEST_ORDER=first\nENV_TEST_KEPT=kept\n"));
			Env::load($this->writeEnv("ENV_TEST_ORDER=second\n"));

			$this->assertEquals('second', Env::get('ENV_TEST_ORDER'));
			$this->assertEquals('kept', Env::get('ENV_TEST_KEPT'));
		}

		/**
		 * Write an environment file to a temporary path.
		 *
		 * @param string $content File content.
		 * @return string
		 */
		private function writeEnv(string $content): string {
			$file = sys_get_temp_dir() . '/kw_env_' . uniqid() . '.env';
			file_put_contents($file, $content);
			$this->files[] = $file;
			return $file;
		}
	}
