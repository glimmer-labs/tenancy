<?php

use Glimmer\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

it('generates a uuid for new tenants', function () {
    $tenant = Tenant::create([
        'name' => 'Auto',
        'hosts' => ['auto.example.com'],
    ]);

    expect($tenant->getKey())->toBeString()
        ->and(Str::isUuid($tenant->getKey()))->toBeTrue();
});

it('keeps an explicitly provided tenant id', function () {
    $tenant = new Tenant([
        'name' => 'Custom',
        'hosts' => ['custom.example.com'],
    ]);
    $tenant->id = 'custom-tenant';
    $tenant->save();

    expect($tenant->getKey())->toBe('custom-tenant');
});

it('uses connection_config database name when present', function () {
    $tenant = Tenant::factory()->make([
        'id' => 'acme',
        'connection_config' => ['database' => 'custom_database'],
    ]);

    expect($tenant->getDatabaseName())->toBe('custom_database');
});

it('uses the app name and tenant id as default database name', function () {
    config()->set('app.name', 'My App');

    $tenant = Tenant::factory()->make(['id' => 'acme']);

    expect($tenant->getDatabaseName())->toBe('my app_acme');
});

it('callback executes with the tenant context and restores the previous tenant', function () {
    $tenant = Tenant::factory()->create();
    $previousTenant = Tenant::factory()->create()->makeCurrent();

    $callback = $tenant->callback(fn () => Tenant::current()?->getKey());

    expect($callback())->toBe($tenant->getKey())
        ->and(Tenant::current()?->getKey())->toBe($previousTenant->getKey());
});

it('callbacks maps each callable to a tenant aware closure', function () {
    $tenant = Tenant::factory()->create()->makeCurrent();

    $callbacks = $tenant->callbacks([
        fn () => 'one',
        fn () => 'two',
    ]);

    expect(array_map(fn (Closure $callback) => $callback(), $callbacks))->toBe(['one', 'two']);
});
