## KrameWork\Database\Schema\SchemaManager

***Table of Contents***
* **Overview** - Information about the class.
* **Examples** - Usage examples.
* **Functions** - Comprehensive list of all functions in the class.

___
### Overview
`SchemaManager` applies SQL revision files to a database. Each revision is one `.sql` file. A file can contain more than one statement.

The name of each file starts with its revision number, for example `001_create_users.sql` or `002_add_name.sql`. Files run in order of revision number. Gaps in the numbers are permitted. Files without the `.sql` extension are ignored.

Revisions are grouped in tracks. Each track has its own revision numbers. The user system uses the `users` track. Use a different track, for example `app`, for application revisions.

The meta table (`_revisions` by default) records each applied revision with its track, file name and Unix time. `SchemaManager` creates the meta table if it does not exist.

Each file runs in its own transaction. If a file fails, that file rolls back and the earlier files stay applied. MySQL does not roll back DDL statements, such as `CREATE TABLE`. If a file with DDL statements fails on MySQL, examine the database before you run the file again.

Write each file for the SQL dialect of your database. Do not use the SQL Server batch separator `GO`.

`update()` changes nothing and returns an error status when:
- A `.sql` file name does not start with a revision number.
- Two files have the same revision number.
- A file that is not applied has a lower number than the current revision.
- The current revision is higher than the highest file number.

> **Note**: Do not change a file after it is applied. Add a new file for each change.
___
### Examples
```php
$schema = new SchemaManager($db);
echo $schema->update('users', DatabaseType::MYSQL->getSchemaDirectory());
echo $schema->update('app', __DIR__ . '/schema');
```

___
### Functions
##### > __construct() : `void`
SchemaManager constructor.

parameter | type | description
--- | --- | ---
`$db` | `Generic` | Database connection
`$table` | `string` | Name of the meta table that records the applied revisions. Default is `_revisions`.

##### > update() : `string`
Applies the new revision files in a directory, in order of revision number. Returns a status message.

parameter | type | description
--- | --- | ---
`$track` | `string` | Name of the revision track, for example `users` or `app`
`$directory` | `string` | Directory that contains the revision files

##### > getRevision() : `int`
Returns the highest applied revision of a track, or 0 if no revision is applied.

parameter | type | description
--- | --- | ---
`$track` | `string` | Name of the revision track
