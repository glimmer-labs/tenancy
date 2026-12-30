<?php

use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function serviceDatabaseName(string $prefix): string
{
    return $prefix.'_'.Str::lower(Str::random(8));
}

it('creates mysql databases on a real server', function () {
    $host = getenv('TEST_MYSQL_HOST');

    if (! $host) {
        $this->markTestSkipped('MySQL service is not configured.');
    }

    Config::set('database.connections.service_mysql', [
        'driver' => 'mysql',
        'host' => $host,
        'port' => (int) (getenv('TEST_MYSQL_PORT') ?: 3306),
        'database' => getenv('TEST_MYSQL_DATABASE') ?: 'mysql',
        'username' => getenv('TEST_MYSQL_USERNAME') ?: 'root',
        'password' => getenv('TEST_MYSQL_PASSWORD') ?: '',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => '',
        'strict' => true,
    ]);

    $databaseName = serviceDatabaseName('glimmer_mysql');
    $tenant = Tenant::factory()->make([
        'database_connection' => 'service_mysql',
        'connection_config' => ['database' => $databaseName],
    ]);
    $connection = DB::connection('service_mysql');

    try {
        (new CreateDatabase($tenant))->handle();

        $exists = $connection->selectOne(
            'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$databaseName]
        );

        expect($exists)->not->toBeNull();

        (new CreateDatabase($tenant))->handle();
    } finally {
        $connection->statement('DROP DATABASE IF EXISTS '.$connection->getQueryGrammar()->wrap($databaseName));
        DB::purge('service_mysql');
    }
});

it('creates postgres databases on a real server', function () {
    $host = getenv('TEST_PGSQL_HOST');

    if (! $host) {
        $this->markTestSkipped('PostgreSQL service is not configured.');
    }

    Config::set('database.connections.service_pgsql', [
        'driver' => 'pgsql',
        'host' => $host,
        'port' => (int) (getenv('TEST_PGSQL_PORT') ?: 5432),
        'database' => getenv('TEST_PGSQL_DATABASE') ?: 'postgres',
        'username' => getenv('TEST_PGSQL_USERNAME') ?: 'postgres',
        'password' => getenv('TEST_PGSQL_PASSWORD') ?: 'postgres',
        'charset' => 'utf8',
        'prefix' => '',
        'search_path' => 'public',
        'sslmode' => 'prefer',
    ]);

    $databaseName = serviceDatabaseName('glimmer_pgsql');
    $tenant = Tenant::factory()->make([
        'database_connection' => 'service_pgsql',
        'connection_config' => ['database' => $databaseName],
    ]);
    $connection = DB::connection('service_pgsql');

    try {
        (new CreateDatabase($tenant))->handle();

        $exists = $connection->selectOne('SELECT datname FROM pg_database WHERE datname = ?', [$databaseName]);

        expect($exists)->not->toBeNull();

        (new CreateDatabase($tenant))->handle();
    } finally {
        $connection->statement('DROP DATABASE IF EXISTS '.$connection->getQueryGrammar()->wrap($databaseName));
        DB::purge('service_pgsql');
    }
});
