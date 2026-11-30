## KrameWork\Utils\Env

***Table of Contents***
* **Overview** - Information about the class.
* **Example** - Example usage of the class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`Env` is a static class that loads `KEY=VALUE` pairs from environment files, such as `.env` or `.env.local`. It keeps the values inside the class. It does not write them to `$_ENV`, `getenv()` or global constants.

File format:
- Each line has one `KEY=VALUE` pair.
- Lines that start with `#` and blank lines are skipped.
- An `export ` prefix before the key is removed.
- Matching single or double quotes around a value are removed. Text after the closing quote is ignored.
- In an unquoted value, a `#` after a space or tab starts a comment. A `#` with no space before it is part of the value (`a#b`).
- To keep ` #` in a value, put the value in quotes.
- All values are strings.

When a key occurs in more than one loaded file, the value from the last file is used.
___
### Example
```php
// Load the shared values, then the local values that replace them.
Env::load(__DIR__ . '/../.env');
Env::load(__DIR__ . '/../.env.local');

$secret = Env::get('WEBHOOK_SECRET');
if ($secret !== null)
	print('Webhook enabled' . PHP_EOL);

print(Env::get('SITE_NAME', 'Untitled') . PHP_EOL); // > Untitled
```
Use absolute paths. A relative path resolves from the current working directory, which can be the public web root.
___
### Functions
##### > load() : `bool`
Load `KEY=VALUE` pairs from an environment file. Values from later files replace values from earlier files. Returns `false` if the file does not exist or cannot be read.

parameter | type | description
--- | --- | ---
`$file` | `string` | Path to the environment file.

##### > get() : `string|null`
Get a loaded environment value. Returns `$default` if the key is not loaded.

parameter | type | description
--- | --- | ---
`$key` | `string` | Name of the value.
`$default` | `string|null` | Value to return if the key is not loaded.
