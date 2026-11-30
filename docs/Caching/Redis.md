## KrameWork\Caching\Redis : IDataCache

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
The `Redis` class provided by KrameWork is a basic interface for Redis which conforms to the `IDataCache` interface, providing compatibility with other caching solutions provided in the same namespace. The class also works with Valkey.
> **Note**: Usage of this class requires the `redis` PHP extension (phpredis) and a Redis server that the server which executes your PHP script can access.

> **Note**: Redis keeps data in shared memory. Every request and other processes can access the data; it is not restricted to a specific user like sessions are. **Don't let sensitive data leak!**

> **Note**: Give each app its own prefix or database to prevent key collisions on a shared server. Without a prefix, `flush()` removes all keys in the selected database. With a prefix, `flush()` only removes keys with that prefix.

> **Note**: The connection opens when the first operation runs. If the server cannot be reached, the first operation throws `CacheOperationException`.

> **Note**: Integers are stored as Redis integers. All other values are stored with `serialize()`.

___
### Examples
Below is a basic example of how to use the class. For a full overview of provided methods, check the function list at the bottom of the document.
```php
$cache = new Redis(); // Defaults to 127.0.0.1:6379
$cache = new Redis('192.168.1.5', 6380); // Non-standard address/port.
$cache = new Redis('127.0.0.1', 6379, 'myapp:'); // Add 'myapp:' to every key, to keep keys apart from other apps.
$cache = new Redis('127.0.0.1', 6379, '', 2, 'secret'); // Use database 2 and a password.

$cache->foo = 'bar'; // Store string 'bar' under key 'foo' using magic setter.
print($cache->foo); // Retrieve the same value using magic getter. Prints 'bar'.

$cache->store('foo', 'bar'); // Equivalent to the previous store operation above.
$cache->store('foo', 'bar', 60); // Same again, but value is only stored for 60 seconds.

$cache->increment('hits'); // Atomic increment. Returns 1 if 'hits' did not exist.

unset($cache->foo); // Manually unset the 'foo' key.
$cache->flush(); // Delete everything in the cache!
```
___
### Functions
##### > __construct() : `void`
Redis constructor. The connection opens when the first operation runs.

parameter | type | description
--- | --- | ---
`$server` | `string` | Redis server address.
`$port` | `int` | Redis server port.
`$prefix` | `string` | Prefix added to every key. Empty for no prefix.
`$database` | `int` | Number of the Redis database.
`$password` | `string\|null` | Password of the Redis server. Null for no password.
`$timeout` | `float` | Connection timeout in seconds.

exception | reason
--- | ---
`CacheOperationException` | The `redis` extension is not installed or enabled.
##### > __get() : `mixed|null`
Obtain a value from the cache. Returns null if the item does not exist. Null is never stored, so it cannot be confused with a stored value.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key of the value.

exception | reason
--- | ---
`CacheOperationException` | Value could not be read from the server.
##### > exists() : `bool`
Check if a value exists in the cache.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key used to store the value.

exception | reason
--- | ---
`CacheOperationException` | Value could not be read from the server.
##### > store() : `void`
Store a value in the cache. Storing `null` removes the key.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key to store the value under.
`$value` | `mixed` | Value to store in the cache.
`$expire` | `int` | 60*60*24*30 >= Unix Timestamp, otherwise seconds. 0 = Never.

exception | reason
--- | ---
`CacheOperationException` | Value could not be stored on the server.
##### > __set() : `void`
Store a value in the cache. Value will not expire, use store() if needed. Storing `null` removes the key.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key to store the value under.
`$value` | `mixed` | Value to store in the cache.

exception | reason
--- | ---
`CacheOperationException` | Value could not be stored on the server.
##### > __unset() : `void`
Remove an item stored in the cache.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key of the item to remove.

exception | reason
--- | ---
`CacheOperationException` | Value could not be removed from the server.
##### > flush() : `void`
Flush the cache, removing all stored data. Without a prefix, all keys in the selected database are removed. With a prefix, only keys with that prefix are removed.

exception | reason
--- | ---
`CacheOperationException` | Cache could not be flushed on the server.
##### > increment() : `int`
Increase an integer value in the cache. A missing value starts at 0. Throws `CacheOperationException` on failure. Returns the new value.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key of the value.
`$weight` | `int` | How much to increment the value.
##### > decrement() : `int`
Decrease an integer value in the cache. A missing value starts at 0. The value can go below 0. Throws `CacheOperationException` on failure. Returns the new value.

parameter | type | description
--- | --- | ---
`$key` | `string` | Key of the value.
`$weight` | `int` | How much to decrement the value.
