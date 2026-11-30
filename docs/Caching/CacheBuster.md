## KrameWork\Caching\CacheBuster

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`CacheBuster` adds the git blob hash of a file to its URL, for example `static/site.css?v=1a2b3c4`. When a file changes in a new commit, its URL changes. Caching services such as CloudFlare then get the new file.

The class reads the hashes of all files at `HEAD` with `git ls-tree`. It keeps the hash table in an `IDataCache`, so git does not run on each request. The cache key includes the modification time of `.git/index`. A `git pull` or checkout changes this file, so the hash table is read again after a deploy.

> **Note**: The server must have `git` installed, `proc_open()` enabled and the `.git` directory present.

> **Note**: Hashes come from `HEAD`. Changes that are not committed do not change the hash.

> **Note**: Without a cache, git runs once for each new instance.

___
### Examples
```php
// Repository root is __DIR__, files are served from __DIR__/public.
$assets = new CacheBuster(__DIR__, 'public', new APCu('myapp:'));

$page = new Template('page.php');
$page->assets = $assets;

// page.php
<link rel="stylesheet" href="/<?= $assets->bust('static/site.css') ?>">

// Output
<link rel="stylesheet" href="/static/site.css?v=1a2b3c4">
```

A path that git does not track is returned unchanged. A leading `/` is kept in the output.
```php
$assets->bust('/static/site.css'); // /static/site.css?v=1a2b3c4
$assets->bust('static/missing.css'); // static/missing.css

$assets = new CacheBuster(__DIR__, 'public', new APCu(), 10, '$file#$hash');
$assets->bust('static/site.css'); // static/site.css#1a2b3c4d5e
```
___
### Functions
##### > __construct() : `void`
CacheBuster constructor.

parameter | type | description
--- | --- | ---
`$repoDir` | `string` | Root directory of the git repository.
`$webRoot` | `string` | Directory in the repository that file paths are relative to. Empty for the repository root.
`$cache` | `IDataCache\|null` | Cache for the hash table. Null runs git for each new instance.
`$hashLength` | `int` | Number of hash characters to use. Default is 7.
`$format` | `string` | URL format. `$file` and `$hash` are replaced. Default is `$file?v=$hash`.
##### > bust() : `string`
Add the hash of a file to its path. Returns the path unchanged if git does not track the file.

parameter | type | description
--- | --- | ---
`$path` | `string` | Path of the file, relative to the web root.

exception | reason
--- | ---
`CacheOperationException` | The cache could not store the hash table.
##### > getHashTable() : `array`
Get the hash of each file that git tracks at `HEAD`, as an array of file path to hash.

exception | reason
--- | ---
`CacheOperationException` | The cache could not store the hash table.
