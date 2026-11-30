<?php
	use KrameWork\Caching\CacheOperationException;
	use KrameWork\Caching\Redis;
	use PHPUnit\Framework\Attributes\RequiresPhpExtension;
	require_once(__DIR__ . '/../src/Caching/Redis.php');

	#[RequiresPhpExtension('redis')]
	class RedisTest extends PHPUnit\Framework\TestCase
	{
		/**
		 * Test that reading a value throws an exception when the server cannot be reached.
		 */
		public function testGetUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			$cache->__get('foo');
		}

		/**
		 * Test that checking a value throws an exception when the server cannot be reached.
		 */
		public function testExistsUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			$cache->exists('foo');
		}

		/**
		 * Test that storing a value throws an exception when the server cannot be reached.
		 */
		public function testStoreUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			$cache->store('foo', 'bar');
		}

		/**
		 * Test that removing a value throws an exception when the server cannot be reached.
		 */
		public function testUnsetUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			unset($cache->foo);
		}

		/**
		 * Test that flushing the cache throws an exception when the server cannot be reached.
		 */
		public function testFlushUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			$cache->flush();
		}

		/**
		 * Test that incrementing a value throws an exception when the server cannot be reached.
		 */
		public function testIncrementUnreachableServerThrows() {
			$cache = new Redis('127.0.0.1', 1);

			$this->expectException(CacheOperationException::class);
			$cache->increment('foo');
		}
	}
