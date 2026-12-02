<?php
	namespace KrameWork\Security;

	/**
	 * Class HTMLSanitizer
	 * Removes unsafe markup from HTML with an allowlist of elements, attributes, URL schemes and styles.
	 *
	 * @package KrameWork\Security
	 */
	class HTMLSanitizer
	{
		const DEFAULT_ELEMENTS = [
			'a' => ['href', 'target', 'rel'],
			'abbr' => [],
			'b' => [],
			'blockquote' => ['cite'],
			'br' => [],
			'caption' => [],
			'cite' => [],
			'code' => [],
			'col' => ['span'],
			'colgroup' => ['span'],
			'dd' => [],
			'del' => ['cite', 'datetime'],
			'details' => ['open'],
			'div' => [],
			'dl' => [],
			'dt' => [],
			'em' => [],
			'figcaption' => [],
			'figure' => [],
			'h1' => [],
			'h2' => [],
			'h3' => [],
			'h4' => [],
			'h5' => [],
			'h6' => [],
			'hr' => [],
			'i' => [],
			'img' => ['src', 'alt', 'width', 'height', 'loading'],
			'ins' => ['cite', 'datetime'],
			'kbd' => [],
			'li' => ['value'],
			'mark' => [],
			'ol' => ['start', 'reversed', 'type'],
			'p' => [],
			'pre' => [],
			'q' => ['cite'],
			's' => [],
			'samp' => [],
			'small' => [],
			'span' => [],
			'strong' => [],
			'sub' => [],
			'summary' => [],
			'sup' => [],
			'table' => [],
			'tbody' => [],
			'td' => ['colspan', 'rowspan'],
			'tfoot' => [],
			'th' => ['colspan', 'rowspan', 'scope'],
			'thead' => [],
			'time' => ['datetime'],
			'tr' => [],
			'u' => [],
			'ul' => [],
			'var' => []
		];

		const DEFAULT_GLOBAL_ATTRIBUTES = ['class', 'title', 'dir', 'lang'];
		const DEFAULT_SCHEMES = ['http', 'https', 'mailto', 'tel'];
		const DEFAULT_STYLES = ['text-align'];

		const DROP_ELEMENTS = [
			'applet', 'base', 'button', 'embed', 'frame', 'frameset', 'head', 'iframe', 'input', 'link', 'math', 'meta', 'noembed',
			'noframes', 'noscript', 'object', 'option', 'param', 'plaintext', 'script', 'select', 'style', 'svg', 'template',
			'textarea', 'title', 'xmp'
		];

		const VOID_ELEMENTS = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
		const URL_ATTRIBUTES = ['action', 'background', 'cite', 'codebase', 'data', 'formaction', 'href', 'longdesc', 'ping', 'poster', 'src'];
		const BLOCKED_ATTRIBUTES = ['srcset', 'imagesrcset'];
		const NUMBER_ATTRIBUTES = ['colspan', 'rowspan', 'span', 'start'];
		const SIZE_ATTRIBUTES = ['width', 'height'];
		const REQUIRED_ATTRIBUTES = ['img' => 'src'];

		const ATTRIBUTE_VALUES = [
			'dir' => ['ltr', 'rtl', 'auto'],
			'loading' => ['lazy', 'eager'],
			'scope' => ['row', 'col', 'rowgroup', 'colgroup'],
			'target' => ['_blank', '_self', '_parent', '_top'],
			'ol.type' => ['1', 'a', 'A', 'i', 'I']
		];

		const BOOLEAN_ATTRIBUTES = ['open', 'reversed'];

		/**
		 * HTMLSanitizer constructor.
		 *
		 * @api __construct
		 * @param array<string, string[]>|null $elements Map of element name to allowed attribute names. Null uses the default allowlist.
		 */
		public function __construct(?array $elements = null) {
			foreach ($elements ?? self::DEFAULT_ELEMENTS as $name => $attributes)
				$this->allowElement($name, $attributes);
		}

		/**
		 * Allow an element and a set of attributes on it. Replaces the attribute list if the element is already allowed.
		 *
		 * @api allowElement
		 * @param string $name Element name, for example 'figure'.
		 * @param string[] $attributes Attribute names allowed on this element.
		 * @return HTMLSanitizer
		 */
		public function allowElement(string $name, array $attributes = []):HTMLSanitizer {
			$this->elements[\strtolower($name)] = \array_map('\strtolower', $attributes);
			return $this;
		}

		/**
		 * Remove an element from the allowlist. The element is removed from the output, but its content is kept.
		 *
		 * @api removeElement
		 * @param string $name Element name.
		 * @return HTMLSanitizer
		 */
		public function removeElement(string $name):HTMLSanitizer {
			unset($this->elements[\strtolower($name)]);
			return $this;
		}

		/**
		 * Set the attributes that are allowed on all allowed elements.
		 *
		 * @api setGlobalAttributes
		 * @param string[] $attributes Attribute names.
		 * @return HTMLSanitizer
		 */
		public function setGlobalAttributes(array $attributes):HTMLSanitizer {
			$this->globalAttributes = \array_map('\strtolower', $attributes);
			return $this;
		}

		/**
		 * Set the URL schemes that are allowed in URL attributes, such as 'href' and 'src'. Relative URLs are always allowed.
		 *
		 * @api setSchemes
		 * @param string[] $schemes Scheme names, for example 'https'.
		 * @return HTMLSanitizer
		 */
		public function setSchemes(array $schemes):HTMLSanitizer {
			$this->schemes = \array_map('\strtolower', $schemes);
			return $this;
		}

		/**
		 * Set the CSS properties that are allowed in the 'style' attribute. An empty list removes all 'style' attributes.
		 *
		 * @api setStyles
		 * @param string[] $properties CSS property names, for example 'text-align'.
		 * @return HTMLSanitizer
		 */
		public function setStyles(array $properties):HTMLSanitizer {
			$this->styles = \array_map('\strtolower', $properties);
			return $this;
		}

		/**
		 * Get the allowed elements, as a map of element name to allowed attribute names.
		 *
		 * @api getElements
		 * @return array<string, string[]>
		 */
		public function getElements():array {
			return $this->elements;
		}

		/**
		 * Get the attributes that are allowed on all allowed elements.
		 *
		 * @api getGlobalAttributes
		 * @return string[]
		 */
		public function getGlobalAttributes():array {
			return $this->globalAttributes;
		}

		/**
		 * Get the URL schemes that are allowed in URL attributes.
		 *
		 * @api getSchemes
		 * @return string[]
		 */
		public function getSchemes():array {
			return $this->schemes;
		}

		/**
		 * Get the CSS properties that are allowed in the 'style' attribute.
		 *
		 * @api getStyles
		 * @return string[]
		 */
		public function getStyles():array {
			return $this->styles;
		}

		/**
		 * Remove all markup that is not on the allowlist and return clean HTML.
		 *
		 * @api sanitize
		 * @param string $html HTML fragment to clean.
		 * @return string
		 */
		public function sanitize(string $html):string {
			if (\trim($html) === '')
				return '';

			$html = \mb_encode_numericentity(\mb_scrub($html, 'UTF-8'), [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');

			$document = new \DOMDocument();
			$errors = \libxml_use_internal_errors(true);
			$document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>', \LIBXML_NONET);
			\libxml_clear_errors();
			\libxml_use_internal_errors($errors);

			return \trim($this->cleanChildren($document));
		}

		/**
		 * @param \DOMNode $node
		 * @return string
		 */
		private function cleanChildren(\DOMNode $node):string {
			$html = '';
			foreach ($node->childNodes as $child)
				$html .= $this->clean($child);

			return $html;
		}

		/**
		 * @param \DOMNode $node
		 * @return string
		 */
		private function clean(\DOMNode $node):string {
			if ($node instanceof \DOMText)
				return \htmlspecialchars($node->data, \ENT_NOQUOTES | \ENT_SUBSTITUTE, 'UTF-8');

			if (!$node instanceof \DOMElement)
				return '';

			$name = \strtolower($node->nodeName);
			if (!isset($this->elements[$name]))
				return \in_array($name, self::DROP_ELEMENTS, true) ? '' : $this->cleanChildren($node);

			$attributes = $this->cleanAttributes($node, $name);
			$required = self::REQUIRED_ATTRIBUTES[$name] ?? null;
			if ($required !== null && !isset($attributes[$required]))
				return '';

			$html = '<' . $name;
			foreach ($attributes as $key => $value)
				$html .= $value === null ? ' ' . $key : ' ' . $key . '="' . \htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8') . '"';

			$html .= '>';
			if (\in_array($name, self::VOID_ELEMENTS, true))
				return $html;

			return $html . $this->cleanChildren($node) . '</' . $name . '>';
		}

		/**
		 * @param \DOMElement $node
		 * @param string $name
		 * @return array<string, string|null>
		 */
		private function cleanAttributes(\DOMElement $node, string $name):array {
			$allowed = \array_merge($this->elements[$name], $this->globalAttributes, $this->styles ? ['style'] : []);
			$attributes = [];
			foreach ($node->attributes as $attribute) {
				$key = \strtolower($attribute->nodeName);
				if (!\in_array($key, $allowed, true))
					continue;

				$value = $this->cleanAttribute($name, $key, \trim($attribute->value));
				if ($value !== false)
					$attributes[$key] = $value;
			}

			if (($attributes['target'] ?? null) === '_blank') {
				$rel = \preg_split('/\s+/', \strtolower($attributes['rel'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY);
				$attributes['rel'] = \implode(' ', \array_unique([...$rel, 'noopener', 'noreferrer']));
			}

			return $attributes;
		}

		/**
		 * @param string $name
		 * @param string $key
		 * @param string $value
		 * @return string|null|false
		 */
		private function cleanAttribute(string $name, string $key, string $value):string|null|false {
			if (\str_starts_with($key, 'on') || \str_contains($key, ':') || \in_array($key, self::BLOCKED_ATTRIBUTES, true))
				return false;

			if (\in_array($key, self::BOOLEAN_ATTRIBUTES, true))
				return null;

			$values = self::ATTRIBUTE_VALUES[$name . '.' . $key] ?? self::ATTRIBUTE_VALUES[$key] ?? null;
			if ($values !== null)
				return \in_array($value, $values, true) ? $value : false;

			if (\in_array($key, self::URL_ATTRIBUTES, true))
				return $this->isSafeUrl($value) ? $value : false;

			if (\in_array($key, self::NUMBER_ATTRIBUTES, true))
				return \preg_match('/^-?\d{1,6}$/', $value) ? $value : false;

			if (\in_array($key, self::SIZE_ATTRIBUTES, true))
				return \preg_match('/^\d{1,5}%?$/', $value) ? $value : false;

			return match ($key) {
				'class' => $this->cleanTokens($value, '/^[A-Za-z0-9_-]+$/'),
				'rel' => $this->cleanTokens(\strtolower($value), '/^[a-z-]+$/'),
				'style' => $this->cleanStyle($value),
				default => $value
			};
		}

		/**
		 * @param string $value
		 * @param string $pattern
		 * @return string|false
		 */
		private function cleanTokens(string $value, string $pattern):string|false {
			$tokens = \preg_split('/\s+/', $value, -1, \PREG_SPLIT_NO_EMPTY);
			$tokens = \array_filter($tokens, fn(string $token): bool => \preg_match($pattern, $token) === 1);
			return $tokens ? \implode(' ', \array_unique($tokens)) : false;
		}

		/**
		 * @param string $value
		 * @return string|false
		 */
		private function cleanStyle(string $value):string|false {
			$declarations = [];
			foreach (\explode(';', $value) as $declaration) {
				$parts = \explode(':', $declaration, 2);
				if (\count($parts) !== 2)
					continue;

				$property = \strtolower(\trim($parts[0]));
				$text = \trim($parts[1]);
				if (\in_array($property, $this->styles, true) && \preg_match('/^[#a-zA-Z0-9 .,%-]+$/', $text))
					$declarations[$property] = $property . ': ' . $text;
			}

			return $declarations ? \implode('; ', $declarations) : false;
		}

		/**
		 * @param string $url
		 * @return bool
		 */
		private function isSafeUrl(string $url):bool {
			$url = \preg_replace('/[\x00-\x20\x7F]+/', '', $url) ?? '';
			if (!\preg_match('/^([^\/?#]*?):/', $url, $match))
				return true;

			return \in_array(\strtolower($match[1]), $this->schemes, true);
		}

		/**
		 * @var array<string, string[]>
		 */
		private array $elements = [];

		/**
		 * @var string[]
		 */
		private array $globalAttributes = self::DEFAULT_GLOBAL_ATTRIBUTES;

		/**
		 * @var string[]
		 */
		private array $schemes = self::DEFAULT_SCHEMES;

		/**
		 * @var string[]
		 */
		private array $styles = self::DEFAULT_STYLES;
	}
