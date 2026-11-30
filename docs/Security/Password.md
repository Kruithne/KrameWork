## KrameWork\Security\Password : IMaskable

***Table of Contents***
* **Overview** - Information about the class.
* **Example** - Example usage of the class.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`Password` is a basic wrapper class for passwords. It provides common features associated with passwords, such as hashing and masking. It's important to note that by itself, this class does not add any extra security to the transfer of passwords, it is simply a helper class.
___
### Example
Below is an example of this class in action.
```php
$pass = new Password('hunter10');

// Get the MD5 hash of this password.
print($pass->asMD5Hash()); // > ebb071e0e0440fd3fd1b2522279fde09

// Get a mask of this password.
print($pass->asMask()); // > ********

// Get a mask of this password using a custom character.
print($pass->asMask('#')); // > ########

// Get the plaintext password.
print($pass); // > hunter10
```
___
### Functions
##### > __construct() : `void`
Password constructor.

parameter | type | description
--- | --- | ---
`$value` | `string` | Plaintext password.

##### > asMD5Hash() : `string`
Return the password as an MD5 hash. Note: MD5 hashes are not secure for password storage.

##### > asMask() : `string`
Return a mask of this password.

parameter | type | description
--- | --- | ---
`$char` | `string` | Mask character (Defaults to *).

##### > asHash() : `string`
Get a one-way hash for this password.

parameter | type | description
--- | --- | ---
`$algorithm` | `string` | Algorithm to hash with (Defaults to `PASSWORD_DEFAULT`).

##### > verify() : `bool`
Verify this password against a given hash.

parameter | type | description
--- | --- | ---
`$hash` | `string` | Hash to check against.

##### > needsRehash() : `bool`
Static. Check if a hash does not match an algorithm and its default cost. Returns true if the hash must be replaced with a new hash. Call it after `verify()` returns true, then store `asHash()` with the same algorithm.

parameter | type | description
--- | --- | ---
`$hash` | `string` | Stored hash.
`$algorithm` | `string` | Algorithm for new hashes (Defaults to `PASSWORD_DEFAULT`).

##### > length() : `int`
Get the length of this password.

##### > __toString() : `string`
Get the plain-text password contained by this object.