<?php
	require_once(__DIR__ . '/../src/Mailing/MailTemplate.php');

	use KrameWork\Mailing\EncodedContent;
	use KrameWork\Mailing\Mail;
	use KrameWork\Mailing\MailTemplate;

	class MailTemplateTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that {key} is escaped in the HTML part and {!key} is not.
		 */
		public function testHtmlValuesEscaped() {
			$mail = new Mail();
			(new MailTemplate('<p>{name}</p>{!body}', null))->apply($mail, ['name' => '<b>&', 'body' => '<i>x</i>']);

			$this->assertEquals('<p>&lt;b&gt;&amp;</p><i>x</i>', quoted_printable_decode((string) $mail->htmlContent));
		}

		/**
		 * Test that values in the plain-text part are not escaped.
		 */
		public function testTextValuesNotEscaped() {
			$mail = new Mail();
			(new MailTemplate(null, 'Hello {name}'))->apply($mail, ['name' => '<b>&']);

			$this->assertEquals('Hello <b>&', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Test that a value that contains a placeholder is not replaced again.
		 */
		public function testValuesNotReplacedTwice() {
			$mail = new Mail();
			(new MailTemplate(null, '{a} {b}'))->apply($mail, ['a' => '{b}', 'b' => 'x']);

			$this->assertEquals('{b} x', quoted_printable_decode((string) $mail->plainContent));
		}

		/**
		 * Test that a template with no HTML source sets no HTML content.
		 */
		public function testTextOnlyTemplate() {
			$mail = new Mail();
			(new MailTemplate(null, 'Hello'))->apply($mail);

			$this->assertFalse($mail->htmlContent->hasContent(), 'Text-only template set HTML content.');
			$this->assertTrue($mail->plainContent->hasContent(), 'Text-only template did not set plain-text content.');
		}

		/**
		 * Test that the plain-text part uses quoted-printable encoding, so non-ASCII text is safe.
		 */
		public function testTextUsesQuotedPrintable() {
			$mail = new Mail();
			(new MailTemplate(null, 'Café'))->apply($mail);

			$this->assertEquals(EncodedContent::E_QUOTED_PRINTABLE, $mail->plainContent->getEncoding());
		}
	}
