<?php
	namespace KrameWork\Utils;

	/**
	 * Class Env
	 * Loads environment files and provides access to their values.
	 *
	 * @package KrameWork\Utils
	 */
	class Env
	{
		/**
		 * @var array<string, string>
		 */
		private static array $values = [];

		/**
		 * Load KEY=VALUE pairs from an environment file. Values from later files replace values from earlier files.
		 *
		 * @api load
		 * @param string $file Path to the environment file.
		 * @return bool False if the file does not exist or cannot be read.
		 */
		static function load(string $file):bool {
			$content = \is_file($file) ? @\file_get_contents($file) : false;
			if ($content === false)
				return false;

			foreach (\preg_split('/\R/', $content) ?: [] as $line) {
				$line = \trim($line);
				if ($line === '' || $line[0] === '#')
					continue;

				if (\str_starts_with($line, 'export '))
					$line = \ltrim(\substr($line, 7));

				$parts = \explode('=', $line, 2);
				if (\count($parts) !== 2)
					continue;

				$key = \trim($parts[0]);
				if ($key === '')
					continue;

				self::$values[$key] = self::parseValue($parts[1]);
			}

			return true;
		}

		/**
		 * Get a loaded environment value.
		 *
		 * @api get
		 * @param string $key Name of the value.
		 * @param string|null $default Value to return if the key is not loaded.
		 * @return string|null
		 */
		static function get(string $key, ?string $default = null):?string {
			return self::$values[$key] ?? $default;
		}

		/**
		 * Parse a raw value. Remove matching quotes, or remove an inline comment from an unquoted value.
		 *
		 * @param string $value Raw text after the equals sign.
		 * @return string
		 */
		private static function parseValue(string $value):string {
			$trimmed = \ltrim($value);
			$quote = $trimmed[0] ?? '';
			if ($quote === '"' || $quote === '\'') {
				$end = \strpos($trimmed, $quote, 1);
				if ($end !== false)
					return \substr($trimmed, 1, $end - 1);
			}

			return \trim(\preg_replace('/\s#.*/s', '', $value) ?? $value);
		}
	}
