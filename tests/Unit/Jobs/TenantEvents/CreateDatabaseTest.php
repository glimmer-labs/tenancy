<?php

use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tests\Stubs\TestingConnection;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\PostgresGrammar;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->tenant = Tenant::factory()->make();
});

it('creates sqlite database', function () {
    $job = (new CreateDatabase($this->tenant));

    $job->handle();

    $dbPath = database_path($this->tenant->getDatabaseName().'.sqlite');
    expect(File::exists($dbPath))->toBeTrue();

    File::delete(database_path($this->tenant->getDatabaseName().'.sqlite'));
});

it('does not append a duplicate suffix to sqlite database names', function () {
    $this->tenant = Tenant::factory()->make(['connection_config' => ['database' => 'existing.sqlite']]);

    (new CreateDatabase($this->tenant))->handle();

    expect(File::exists(database_path('existing.sqlite')))->toBeTrue()
        ->and(File::exists(database_path('existing.sqlite.sqlite')))->toBeFalse();

    File::delete(database_path('existing.sqlite'));
});

it('creates mysql databases on the tenant connection', function () {
    $connection = new TestingConnection('mysql', MySqlGrammar::class);

    DB::extend('fake_mysql', fn () => $connection);
    Config::set('database.connections.fake_mysql', ['driver' => 'fake_mysql']);

    $tenant = Tenant::factory()->make([
        'database_connection' => 'fake_mysql',
        'connection_config' => ['database' => 'tenant_database'],
    ]);

    (new CreateDatabase($tenant))->handle();

    expect($connection->statements)->toBe(['CREATE DATABASE IF NOT EXISTS `tenant_database`']);
});

it('creates missing postgres databases and skips existing ones', function () {
    $connection = new TestingConnection('pgsql', PostgresGrammar::class);

    DB::extend('fake_pgsql', fn () => $connection);
    Config::set('database.connections.fake_pgsql', ['driver' => 'fake_pgsql']);

    $tenant = Tenant::factory()->make([
        'database_connection' => 'fake_pgsql',
        'connection_config' => ['database' => 'tenant_database'],
    ]);

    (new CreateDatabase($tenant))->handle();

    expect($connection->queries)->toHaveCount(1)
        ->and($connection->disconnects)->toBe(1)
        ->and($connection->statements)->toBe(['CREATE DATABASE "tenant_database"']);

    $existingConnection = new TestingConnection('pgsql', PostgresGrammar::class, ['?column?' => 1]);
    DB::extend('fake_pgsql_existing', fn () => $existingConnection);
    Config::set('database.connections.fake_pgsql_existing', ['driver' => 'fake_pgsql_existing']);

    $existingTenant = Tenant::factory()->make([
        'database_connection' => 'fake_pgsql_existing',
        'connection_config' => ['database' => 'existing_database'],
    ]);

    (new CreateDatabase($existingTenant))->handle();

    expect($existingConnection->disconnects)->toBe(0)
        ->and($existingConnection->statements)->toBe([]);
});

it('creates missing sql server databases and skips existing ones', function () {
    $connection = new TestingConnection('sqlsrv', SqlServerGrammar::class);

    DB::extend('fake_sqlsrv', fn () => $connection);
    Config::set('database.connections.fake_sqlsrv', ['driver' => 'fake_sqlsrv']);

    $tenant = Tenant::factory()->make([
        'database_connection' => 'fake_sqlsrv',
        'connection_config' => ['database' => 'tenant_database'],
    ]);

    (new CreateDatabase($tenant))->handle();

    expect($connection->queries)->toHaveCount(1)
        ->and($connection->statements)->toBe(['CREATE DATABASE [tenant_database]']);

    $existingConnection = new TestingConnection('sqlsrv', SqlServerGrammar::class, ['name' => 'existing_database']);
    DB::extend('fake_sqlsrv_existing', fn () => $existingConnection);
    Config::set('database.connections.fake_sqlsrv_existing', ['driver' => 'fake_sqlsrv_existing']);

    $existingTenant = Tenant::factory()->make([
        'database_connection' => 'fake_sqlsrv_existing',
        'connection_config' => ['database' => 'existing_database'],
    ]);

    (new CreateDatabase($existingTenant))->handle();

    expect($existingConnection->statements)->toBe([]);
});
