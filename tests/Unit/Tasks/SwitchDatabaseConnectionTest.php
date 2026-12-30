<?php

use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tasks\SwitchDatabaseConnectionTask;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->defaultConnection = DB::getDefaultConnection();
    $this->tenant = Tenant::factory()->create();

    $this->anotherTenant = Tenant::factory()->create([
        'database_connection' => 'mysql',
        'connection_config' => [
            'driver' => 'mysql',
            'database' => 'another',
        ],
    ]);

    Config::set('multitenancy.switch_tenant_tasks', [SwitchDatabaseConnectionTask::class]);
});

test('creating tenant connection will merge configs', function () {
    $this->anotherTenant->makeCurrent();

    expect(Config::get("database.connections.{$this->anotherTenant->getKey()}"))->toBe(array_merge(
        Config::get("database.connections.{$this->anotherTenant->database_connection}"),
        $this->anotherTenant->connection_config?->toArray(),
    ));

    $this->anotherTenant->forgetCurrent();
});

test('switching tenant will switch default connection', function () {
    $this->tenant->makeCurrent();

    expect(DB::getDefaultConnection())->toBe($this->tenant->getKey());

    $this->anotherTenant->makeCurrent();

    expect(DB::getDefaultConnection())->toBe($this->anotherTenant->getKey());

    Tenant::forgetCurrent();

    expect(DB::getDefaultConnection())->toBe($this->defaultConnection);
});

test('throws a clear exception for an unknown database connection', function () {
    $tenant = Tenant::factory()->create(['database_connection' => 'missing']);

    expect(fn () => $tenant->makeCurrent())->toThrow(RuntimeException::class, 'Database connection [missing] not found.');
});

test('normalizes sqlite database names with and without a suffix', function () {
    Config::set('database.connections.tenant_sqlite', [
        'driver' => 'sqlite',
        'database' => ':memory:',
    ]);

    $tenant = Tenant::factory()->create([
        'id' => 'suffixed',
        'database_connection' => 'tenant_sqlite',
        'connection_config' => ['database' => 'tenant.sqlite'],
    ]);

    $plainTenant = Tenant::factory()->create([
        'id' => 'plain',
        'database_connection' => 'tenant_sqlite',
        'connection_config' => ['database' => 'tenant_plain'],
    ]);

    try {
        $tenant->makeCurrent();
        expect(Config::get("database.connections.{$tenant->getKey()}.database"))->toBe(database_path('tenant.sqlite'));

        $plainTenant->makeCurrent();
        expect(Config::get("database.connections.{$plainTenant->getKey()}.database"))->toBe(database_path('tenant_plain.sqlite'));
    } finally {
        Tenant::forgetCurrent();
    }
});
