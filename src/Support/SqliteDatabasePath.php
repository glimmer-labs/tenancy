<?php

namespace Glimmer\Tenancy\Support;

class SqliteDatabasePath
{
    public static function resolve(string $databaseName): string
    {
        if ($databaseName === ':memory:') {
            return $databaseName;
        }

        if (str_starts_with($databaseName, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $databaseName)) {
            return $databaseName;
        }

        if (str_ends_with($databaseName, '.sqlite')) {
            return database_path($databaseName);
        }

        return database_path($databaseName.'.sqlite');
    }
}
