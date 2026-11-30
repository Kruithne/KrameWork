<?php
	use KrameWork\Caching\CacheBuster;
	use KrameWork\Caching\FileCache;
	require_once(__DIR__ . '/../src/Caching/CacheBuster.php');
	require_once(__DIR__ . '/../src/Caching/FileCache.php');

	class CacheBusterTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * @var string
		 */
		private string $repo;

		/**
		 * Create a git repository with one committed file.
		 */
		protected function setUp(): void {
			$this->repo = sys_get_temp_dir() . '/kw_cache_bust_' . uniqid();
			mkdir($this->repo . '/public/static', 0777, true);
			$this->git('init', '-q');
			$this->commitFile('public/static/site.css', 'body {}');
		}

		/**
		 * Remove the git repository.
		 */
		protected function tearDown(): void {
			$this->removeDir($this->repo);
		}

		/**
		 * Test that bust() adds the short git blob hash of a tracked file.
		 */
		public function testBustAddsHash() {
			$buster = new CacheBuster($this->repo);
			$hash = $this->blobHash('public/static/site.css');

			$this->assertEquals('public/static/site.css?v=' . $hash, $buster->bust('public/static/site.css'));
		}

		/**
		 * Test that a leading slash is kept in the output and ignored for the lookup.
		 */
		public function testBustKeepsLeadingSlash() {
			$buster = new CacheBuster($this->repo);
			$hash = $this->blobHash('public/static/site.css');

			$this->assertEquals('/public/static/site.css?v=' . $hash, $buster->bust('/public/static/site.css'));
		}

		/**
		 * Test that bust() returns the path unchanged for a file that git does not track.
		 */
		public function testBustUntrackedFile() {
			$buster = new CacheBuster($this->repo);
			$this->assertEquals('static/missing.css', $buster->bust('static/missing.css'));
		}

		/**
		 * Test that paths are relative to the web root when one is given.
		 */
		public function testBustWebRoot() {
			$buster = new CacheBuster($this->repo, 'public');
			$hash = $this->blobHash('public/static/site.css');

			$this->assertEquals('static/site.css?v=' . $hash, $buster->bust('static/site.css'));
		}

		/**
		 * Test that the format and hash length are applied to the output.
		 */
		public function testBustFormat() {
			$buster = new CacheBuster($this->repo, 'public', null, 10, '$file#$hash');
			$hash = $this->blobHash('public/static/site.css', 10);

			$this->assertEquals('static/site.css#' . $hash, $buster->bust('static/site.css'));
		}

		/**
		 * Test that a cached hash table is replaced after a new commit.
		 */
		public function testCacheUpdatesAfterCommit() {
			$cache = new FileCache($this->repo . '/cache.dat', false);
			(new CacheBuster($this->repo, 'public', $cache))->bust('static/site.css');

			$this->commitFile('public/static/site.css', 'body { color: red; }');
			touch($this->repo . '/.git/index', time() + 10);

			$buster = new CacheBuster($this->repo, 'public', $cache);
			$hash = $this->blobHash('public/static/site.css');

			$this->assertEquals('static/site.css?v=' . $hash, $buster->bust('static/site.css'));
		}

		/**
		 * Test that two web roots that share one cache get different hash tables.
		 */
		public function testCacheKeptApartForWebRoots() {
			$cache = new FileCache($this->repo . '/cache.dat', false);
			(new CacheBuster($this->repo, 'public', $cache))->bust('static/site.css');

			$buster = new CacheBuster($this->repo, '', $cache);
			$hash = $this->blobHash('public/static/site.css');

			$this->assertEquals('public/static/site.css?v=' . $hash, $buster->bust('public/static/site.css'));
		}

		/**
		 * Run a git command in the repository and return its output.
		 */
		private function git(string ...$args): string {
			$command = 'git -C ' . escapeshellarg($this->repo) . ' -c user.name=test -c user.email=test@test ' . implode(' ', array_map('escapeshellarg', $args));
			exec($command . ' 2>&1', $output, $code);
			$this->assertEquals(0, $code, implode("\n", $output));

			return implode("\n", $output);
		}

		/**
		 * Write a file and commit it.
		 */
		private function commitFile(string $path, string $content): void {
			file_put_contents($this->repo . '/' . $path, $content);
			$this->git('add', $path);
			$this->git('commit', '-q', '-m', 'update');
		}

		/**
		 * Get the short blob hash of a file at HEAD.
		 */
		private function blobHash(string $path, int $length = 7): string {
			return substr($this->git('rev-parse', 'HEAD:' . $path), 0, $length);
		}

		/**
		 * Remove a directory and its contents.
		 */
		private function removeDir(string $dir): void {
			foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
				chmod($item->getPathname(), 0777);
				$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
			}
			rmdir($dir);
		}
	}
