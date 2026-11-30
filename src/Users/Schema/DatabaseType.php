<?php
	namespace KrameWork\Users\Schema;

	/**
	 * Enum DatabaseType
	 * Type of database that contains the user tables.
	 *
	 * @package KrameWork\Users\Schema
	 */
	enum DatabaseType: string
	{
		case MYSQL = 'mysql';
		case POSTGRESQL = 'pgsql';
		case SQLITE = 'sqlite';
		case MSSQL = 'mssql';

		/**
		 * Returns the directory that contains the revision files of the user tables for this database type.
		 *
		 * @api getSchemaDirectory
		 * @return string
		 */
		public function getSchemaDirectory(): string {
			return \dirname(__DIR__, 3) . '/resources/schema/users/' . $this->value;
		}
	}
