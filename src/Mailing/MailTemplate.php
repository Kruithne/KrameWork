<?php
	namespace KrameWork\Mailing;

	require_once(__DIR__ . '/Mail.php');
	require_once(__DIR__ . '/EncodedContent.php');

	/**
	 * Class MailTemplate
	 * HTML and plain-text mail body with {key} placeholders.
	 *
	 * @package KrameWork\Mailing
	 */
	class MailTemplate
	{
		/**
		 * MailTemplate constructor.
		 *
		 * @api __construct
		 * @param string|null $html HTML source. Null to send plain text only.
		 * @param string|null $text Plain-text source. Null to send HTML only.
		 */
		public function __construct(private ?string $html, private ?string $text) {}

		/**
		 * Fill the placeholders and set the content of a mail.
		 * In the HTML part, {key} is escaped and {!key} is not.
		 *
		 * @api apply
		 * @param Mail $mail Mail to set the content of.
		 * @param array<string, string> $values Values for the placeholders.
		 */
		public function apply(Mail $mail, array $values = []): void {
			if ($this->html !== null)
				$mail->htmlContent->setContent(\strtr($this->html, self::map($values, true)));

			if ($this->text !== null) {
				$mail->plainContent->setEncoding(EncodedContent::E_QUOTED_PRINTABLE);
				$mail->plainContent->setContent(\strtr($this->text, self::map($values, false)));
			}
		}

		/**
		 * Build the placeholder map for one part.
		 *
		 * @internal
		 * @param array<string, string> $values Values for the placeholders.
		 * @param bool $escape Escape {key} values for HTML.
		 * @return array<string, string>
		 */
		private static function map(array $values, bool $escape): array {
			$map = [];
			foreach ($values as $key => $value) {
				$map['{' . $key . '}'] = $escape ? \htmlspecialchars($value, \ENT_QUOTES | \ENT_HTML5) : $value;
				$map['{!' . $key . '}'] = $value;
			}
			return $map;
		}
	}
