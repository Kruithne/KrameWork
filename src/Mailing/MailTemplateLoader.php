<?php
	namespace KrameWork\Mailing;

	use KrameWork\Caching\CacheOperationException;
	use KrameWork\Caching\IDataCache;

	require_once(__DIR__ . '/../Caching/IDataCache.php');
	require_once(__DIR__ . '/../Caching/CacheOperationException.php');
	require_once(__DIR__ . '/FileNotFoundException.php');
	require_once(__DIR__ . '/MailTemplate.php');

	/**
	 * Class MailTemplateLoader
	 * Loads mail templates from a directory and puts them into a shared layout.
	 *
	 * @package KrameWork\Mailing
	 */
	class MailTemplateLoader
	{
		private const CACHE_KEY = '_kwMailTemplate';

		/**
		 * MailTemplateLoader constructor.
		 *
		 * @api __construct
		 * @param string $directory Directory that contains the template files.
		 * @param string|null $layout Name of the layout file, without the extension. Null for no layout.
		 * @param IDataCache|null $cache Cache for the loaded templates. Null to read the files each time.
		 * @param int $cacheTTL Time in seconds to keep a template in the cache. Zero for no limit.
		 */
		public function __construct(private string $directory, private ?string $layout = 'base', private ?IDataCache $cache = null, private int $cacheTTL = 0) {}

		/**
		 * Load a template and put it into the layout.
		 *
		 * @api load
		 * @param string $name Name of the template, without the extension.
		 * @return MailTemplate
		 * @throws FileNotFoundException
		 * @throws CacheOperationException
		 */
		public function load(string $name): MailTemplate {
			$key = self::CACHE_KEY . \md5($this->directory . ':' . $this->layout . ':' . $name);
			$cached = $this->cache?->__get($key);

			if (\is_array($cached)) {
				/** @var array{html: string|null, text: string|null} $cached */
				return new MailTemplate($cached['html'], $cached['text']);
			}

			$html = $this->compose($name, 'html');
			$text = $this->compose($name, 'txt');
			if ($html === null && $text === null)
				throw new FileNotFoundException('Mail template ' . $name . ' has no .html or .txt file.');

			$this->cache?->store($key, ['html' => $html, 'text' => $text], $this->cacheTTL);

			return new MailTemplate($html, $text);
		}

		/**
		 * Read one part of a template and put it into the layout.
		 *
		 * @internal
		 * @param string $name Name of the template.
		 * @param string $extension File extension of the part.
		 * @return string|null
		 * @throws FileNotFoundException
		 */
		private function compose(string $name, string $extension): ?string {
			$body = $this->read($name . '.' . $extension);
			if ($body === null)
				return null;

			$layout = $this->layout === null ? null : $this->read($this->layout . '.' . $extension);
			return $layout === null ? $body : \str_replace('{!content}', $body, $layout);
		}

		/**
		 * Read a file from the template directory.
		 *
		 * @internal
		 * @param string $file File name.
		 * @return string|null
		 * @throws FileNotFoundException
		 */
		private function read(string $file): ?string {
			$path = $this->directory . \DIRECTORY_SEPARATOR . $file;
			if (!\is_file($path))
				return null;

			$data = \file_get_contents($path);
			if ($data === false)
				throw new FileNotFoundException('Mail template file ' . $path . ' cannot be accessed.');

			return $data;
		}
	}
