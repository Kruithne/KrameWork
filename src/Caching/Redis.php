<?php
	namespace KrameWork\Caching;

	require_once(__DIR__ . '/IDataCache.php');
	require_once(__DIR__ . '/CacheOperationException.php');

	/**
	 * Class Redis
	 * Interface layer for Redis.
	 *
	 * @package KrameWork\Caching
	 */
	class Redis implements IDataCache
	{
		private const MAX_RELATIVE_EXPIRE = 60*60*24*30;
		private const SCAN_COUNT = 1000;

		/**
		 * Redis constructor.
		 * The connection opens when the first operation runs.
		 *
		 * @api __construct
		 * @param string $server Redis server address.
		 * @param int $port Redis server port.
		 * @param string $prefix Prefix added to every key. Empty for no prefix.
		 * @param int $database Number of the Redis database.
		 * @param string|null $password Password of the Redis server. Null for no password.
		 * @param float $timeout Connection timeout in seconds.
		 * @throws CacheOperationException
		 */
		public function __construct(private string $server = '127.0.0.1', private int $port = 6379, private string $prefix = '', private int $database = 0, private ?string $password = null, private float $timeout = 1.0) {
			if (!\extension_loaded('redis'))
				throw new CacheOperationException('Redis extension is not installed or enabled.');
		}

		/**
		 * Obtain a value from the cache.
		 * Returns null if the item does not exist.
		 * Null is never stored, so it cannot be confused with a stored value.
		 *
		 * @api __get
		 * @param string $key Key of the value.
		 * @return mixed|null
		 * @throws CacheOperationException
		 */
		public function __get(string $key): mixed {
			$data = $this->call('Unable to read value: ' . $key, fn(\Redis $redis) => $redis->get($this->prefix . $key));
			if ($data === false)
				return null;

			if (!\is_string($data))
				throw new CacheOperationException('Unable to read value: ' . $key);

			return \preg_match('/^-?\d+$/', $data) === 1 ? (int) $data : \unserialize($data);
		}

		/**
		 * Store a value in the cache.
		 * Storing null removes the key.
		 *
		 * @api store
		 * @param string $key Key to store the value under.
		 * @param mixed $value Value to store in the cache.
		 * @param int $expire 60*60*24*30 >= Unix Timestamp, otherwise seconds. 0 = Never.
		 * @throws CacheOperationException
		 */
		public function store(string $key, mixed $value, int $expire = 0): void {
			if ($value === null) {
				$this->__unset($key);
				return;
			}

			if ($expire > self::MAX_RELATIVE_EXPIRE) {
				$expire -= \time();
				if ($expire <= 0) {
					$this->__unset($key);
					return;
				}
			}

			$data = \is_int($value) ? (string) $value : \serialize($value);
			$options = $expire > 0 ? ['ex' => $expire] : [];

			if ($this->call('Unable to store value: ' . $key, fn(\Redis $redis) => $redis->set($this->prefix . $key, $data, $options)) !== true)
				throw new CacheOperationException('Unable to store value: ' . $key);
		}

		/**
		 * Check if a value exists in the cache.
		 *
		 * @api exists
		 * @param string $key Key used to store the value.
		 * @return bool True if the key exists in the cache.
		 * @throws CacheOperationException
		 */
		public function exists(string $key): bool {
			$count = $this->call('Unable to read value: ' . $key, fn(\Redis $redis) => $redis->exists($this->prefix . $key));
			if (!\is_int($count))
				throw new CacheOperationException('Unable to read value: ' . $key);

			return $count > 0;
		}

		/**
		 * Store a value in the cache.
		 * Value will not expire, use store() if needed.
		 * Storing null removes the key.
		 *
		 * @api __set
		 * @param string $key Key to store the value under.
		 * @param mixed $value Value to store in the cache.
		 * @throws CacheOperationException
		 */
		public function __set(string $key, mixed $value): void {
			$this->store($key, $value);
		}

		/**
		 * Remove an item stored in the cache.
		 *
		 * @api __unset
		 * @param string $key Key of the item to remove.
		 * @throws CacheOperationException
		 */
		public function __unset(string $key): void {
			if (!\is_int($this->call('Unable to remove value: ' . $key, fn(\Redis $redis) => $redis->del($this->prefix . $key))))
				throw new CacheOperationException('Unable to remove value: ' . $key);
		}

		/**
		 * Flush the cache, removing all stored data.
		 * Without a prefix, all keys in the selected database are removed.
		 * With a prefix, only keys with that prefix are removed.
		 *
		 * @api flush
		 * @throws CacheOperationException
		 */
		public function flush(): void {
			$this->call('Unable to flush cache.', function(\Redis $redis) {
				if ($this->prefix === '') {
					if ($redis->flushDB() !== true)
						throw new CacheOperationException('Unable to flush cache.');

					return;
				}

				$pattern = \addcslashes($this->prefix, '*?[]\\') . '*';
				$iterator = null;
				do {
					$keys = $redis->scan($iterator, $pattern, self::SCAN_COUNT);
					if (\is_array($keys) && \count($keys) > 0)
						$redis->del($keys);
				} while ($iterator > 0);
			});
		}

		/**
		 * Increase an integer value in the cache.
		 * A missing value starts at 0.
		 *
		 * @api increment
		 * @param string $key Key of the value.
		 * @param int $weight How much to increment the value.
		 * @return int The new value.
		 * @throws CacheOperationException
		 */
		public function increment(string $key, int $weight = 1): int {
			$value = $this->call('Unable to increment value: ' . $key, fn(\Redis $redis) => $redis->incrBy($this->prefix . $key, $weight));
			if (!\is_int($value))
				throw new CacheOperationException('Unable to increment value: ' . $key);

			return $value;
		}

		/**
		 * Decrease an integer value in the cache.
		 * A missing value starts at 0. The value can go below 0.
		 *
		 * @api decrement
		 * @param string $key Key of the value.
		 * @param int $weight How much to decrement the value.
		 * @return int The new value.
		 * @throws CacheOperationException
		 */
		public function decrement(string $key, int $weight = 1): int {
			$value = $this->call('Unable to decrement value: ' . $key, fn(\Redis $redis) => $redis->decrBy($this->prefix . $key, $weight));
			if (!\is_int($value))
				throw new CacheOperationException('Unable to decrement value: ' . $key);

			return $value;
		}

		/**
		 * Run an operation on the Redis connection.
		 * Opens the connection if it is not open.
		 *
		 * @param string $error Message of the exception if the operation fails.
		 * @param \Closure(\Redis): mixed $operation Operation to run.
		 * @return mixed Result of the operation.
		 * @throws CacheOperationException
		 */
		private function call(string $error, \Closure $operation): mixed {
			try {
				if ($this->cache === null) {
					$redis = new \Redis();
					if (!$redis->connect($this->server, $this->port, $this->timeout))
						throw new CacheOperationException($error);

					if ($this->password !== null && !$redis->auth($this->password))
						throw new CacheOperationException($error);

					if ($this->database !== 0 && !$redis->select($this->database))
						throw new CacheOperationException($error);

					$this->cache = $redis;
				}

				return $operation($this->cache);
			} catch (\RedisException) {
				throw new CacheOperationException($error);
			}
		}

		/**
		 * @var \Redis|null
		 */
		private ?\Redis $cache = null;
	}
