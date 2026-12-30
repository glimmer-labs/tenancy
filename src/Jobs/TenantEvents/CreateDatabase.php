<?php

namespace Glimmer\Tenancy\Jobs\TenantEvents;

use Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue;
use Glimmer\Tenancy\Support\SqliteDatabasePath;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class CreateDatabase extends TenantEventQueue
{
    public function handle(): void
    {
        $databaseName = $this->tenant->getDatabaseName();

        $databaseConnection = $this->tenant->database_connection ?? Config::get('multitenancy.tenant_database_connection_name') ?? Config::get('database.default');

        $connection = DB::connection($databaseConnection);

        switch ($connection->getDriverName()) {
            case 'sqlite':
                $databasePath = SqliteDatabasePath::resolve($databaseName);

                if ($databasePath !== ':memory:' && ! file_exists($databasePath)) {
                    touch($databasePath);
                }
                break;
            case 'pgsql':
                if ($connection->selectOne(
                    /** @lang PostgreSQL */ 'SELECT 1 FROM pg_database WHERE datname = ?',
                    [$databaseName])
                ) {
                    break;
                }

                $connection->disconnect();
                $connection->statement('CREATE DATABASE '.$connection->getQueryGrammar()->wrap($databaseName));
                break;
            case 'sqlsrv':
                if ($connection->selectOne(
                    /** @lang TSQL */ 'SELECT 1 FROM sys.databases WHERE name = ?',
                    [$databaseName])
                ) {
                    break;
                }

                $connection->statement('CREATE DATABASE '.$connection->getQueryGrammar()->wrap($databaseName));
                break;
            default:
                $connection->statement('CREATE DATABASE IF NOT EXISTS '.$connection->getQueryGrammar()->wrap($databaseName));
                break;
        }
    }
}
