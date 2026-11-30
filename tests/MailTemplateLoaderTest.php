<?php
	require_once(__DIR__ . '/../src/Mailing/MailTemplateLoader.php');
	require_once(__DIR__ . '/../src/Caching/FileCache.php');

	use KrameWork\Caching\FileCache;
	use KrameWork\Mailing\FileNotFoundException;
	use KrameWork\Mailing\Mail;
	use KrameWork\Mailing\MailTemplateLoader;

	class MailTemplateLoaderTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * @var string
		 */
		private string $dir;

		/**
		 * Create a template directory with a layout and a verification template.
		 */
		protected function setUp(): void {
			$this->dir = sys_get_temp_dir() . '/kw_mail_template_' . uniqid();
			mkdir($this->dir);
			file_put_contents($this->dir . '/base.html', '<div>{!content}</div><p>{host}</p>');
			file_put_contents($this->dir . '/base.txt', '== {!content} ==');
			file_put_contents($this->dir . '/verify.html', '<b>{code}</b>');
			file_put_contents($this->dir . '/verify.txt', 'Code {code}');
		}

		/**
		 * Remove the template directory.
		 */
		protected function tearDown(): void {
			array_map('unlink', glob($this->dir . '/*') ?: []);
			rmdir($this->dir);
		}

		/**
		 * Test that both parts are put into the layout, and that layout placeholders are filled.
		 */
		public function testLayoutWrapsParts() {
			$mail = $this->render(new MailTemplateLoader($this->dir), 'verify');

			$this->assertEquals('<div><b>123</b></div><p>bar.net</p>', quoted_printable_decode((string) $mail->htmlContent));
			$this->assertEquals('== Code 123 ==', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Test that a template with only a .txt file sets no HTML content, even with an HTML layout.
		 */
		public function testTextOnlyTemplate() {
			file_put_contents($this->dir . '/notice.txt', 'Notice');
			$mail = $this->render(new MailTemplateLoader($this->dir), 'notice');

			$this->assertFalse($mail->htmlContent->hasContent(), 'Text-only template set HTML content.');
			$this->assertEquals('== Notice ==', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Test that load() throws for a template with no .html or .txt file.
		 */
		public function testMissingTemplateThrows() {
			$this->expectException(FileNotFoundException::class);
			(new MailTemplateLoader($this->dir))->load('missing');
		}

		/**
		 * Test that a cached template is used and the file is not read again.
		 */
		public function testCacheUsed() {
			$cache = new FileCache($this->dir . '/cache.dat', false);
			$this->render(new MailTemplateLoader($this->dir, 'base', $cache), 'verify');

			file_put_contents($this->dir . '/verify.txt', 'Changed');
			$mail = $this->render(new MailTemplateLoader($this->dir, 'base', $cache), 'verify');

			$this->assertEquals('== Code 123 ==', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Test that loaders with different layouts do not share cache entries.
		 */
		public function testCacheSeparatesLayouts() {
			$cache = new FileCache($this->dir . '/cache.dat', false);
			$this->render(new MailTemplateLoader($this->dir, 'base', $cache), 'verify');
			$mail = $this->render(new MailTemplateLoader($this->dir, null, $cache), 'verify');

			$this->assertEquals('Code 123', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Load a template and apply it to a new mail.
		 *
		 * @param MailTemplateLoader $loader Loader to use.
		 * @param string $name Name of the template.
		 * @return Mail
		 */
		private function render(MailTemplateLoader $loader, string $name): Mail {
			$mail = new Mail();
			$loader->load($name)->apply($mail, ['code' => '123', 'host' => 'bar.net']);
			return $mail;
		}
	}
