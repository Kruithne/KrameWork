<?php
	namespace KrameWork\Caching;

	require_once(__DIR__ . '/IDataCache.php');

	/**
	 * Class CacheBuster
	 * Adds the git blob hash of a file to its URL.
	 *
	 * @package KrameWork\Caching
	 */
	class CacheBuster
	{
		private const CACHE_KEY = '_kwCacheBust';
		private const CACHE_EXPIRE = 86400;
		private const NULL_DEVICE = \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

		/**
		 * CacheBuster constructor.
		 *
		 * @api __construct
		 * @param string $repoDir Root directory of the git repository.
		 * @param string $webRoot Directory in the repository that file paths are relative to. Empty for the repository root.
		 * @param IDataCache|null $cache Cache for the hash table. Null runs git for each new instance.
		 * @param int $hashLength Number of hash characters to use.
		 * @param string $format URL format. $file and $hash are replaced.
		 */
		public function __construct(private string $repoDir, private string $webRoot = '', private ?IDataCache $cache = null, private int $hashLength = 7, private string $format = '$file?v=$hash') {}

		/**
		 * Add the hash of a file to its path.
		 * Returns the path unchanged if git does not track the file.
		 *
		 * @api bust
		 * @param string $path Path of the file, relative to the web root.
		 * @return string
		 * @throws CacheOperationException
		 */
		public function bust(string $path): string {
			$hash = $this->getHashTable()[\ltrim($path, '/')] ?? null;
			if ($hash === null)
				return $path;

			return \strtr($this->format, ['$file' => $path, '$hash' => $hash]);
		}

		/**
		 * Get the hash of each file that git tracks at HEAD.
		 *
		 * @api getHashTable
		 * @return array<string, string> Hash for each file path.
		 * @throws CacheOperationException
		 */
		public function getHashTable(): array {
			if ($this->hashes !== null)
				return $this->hashes;

			$indexFile = $this->repoDir . '/.git/index';
			\clearstatcache(true, $indexFile);
			$mtime = \is_file($indexFile) ? \filemtime($indexFile) : false;

			if ($this->cache === null || $mtime === false)
				return $this->hashes = $this->readGitHashes();

			$key = self::CACHE_KEY . \md5($this->getGitDir() . ':' . $this->hashLength . ':' . $mtime);
			$cached = $this->cache->__get($key);

			if (\is_array($cached)) {
				/** @var array<string, string> $cached */
				return $this->hashes = $cached;
			}

			$this->hashes = $this->readGitHashes();
			$this->cache->store($key, $this->hashes, self::CACHE_EXPIRE);

			return $this->hashes;
		}

		/**
		 * Get the directory that git runs in.
		 *
		 * @return string
		 */
		private function getGitDir(): string {
			return $this->webRoot === '' ? $this->repoDir : $this->repoDir . '/' . $this->webRoot;
		}

		/**
		 * Read the blob hash of each tracked file from git.
		 *
		 * @return array<string, string> Hash for each file path.
		 */
		private function readGitHashes(): array {
			$process = \proc_open(['git', '-C', $this->getGitDir(), 'ls-tree', '-r', '-z', 'HEAD'], [1 => ['pipe', 'w'], 2 => ['file', self::NULL_DEVICE, 'w']], $pipes);
			if ($process === false)
				return [];

			$output = \stream_get_contents($pipes[1]);
			\fclose($pipes[1]);

			if (\proc_close($process) !== 0 || $output === false)
				return [];

			\preg_match_all('/\S+ \S+ (\S+)\t([^\0]+)/', $output, $matches);
			$hashes = \array_map(fn(string $hash) => \substr($hash, 0, $this->hashLength), $matches[1]);

			return \array_combine($matches[2], $hashes);
		}

		/**
		 * @var array<string, string>|null
		 */
		private ?array $hashes = null;
	}
