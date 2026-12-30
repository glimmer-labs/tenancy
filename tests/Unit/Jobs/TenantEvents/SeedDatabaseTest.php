<?php

use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase;
use Glimmer\Tenancy\Jobs\TenantEvents\SeedDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tests\Stubs\Seeders\TestSeeder;
use Illuminate\Contracts\Container\BindingResolutionException;

beforeEach(function () {
    $this->tenant = Tenant::factory()->make();
});

it('seeds tenant database', function () {
    (new CreateDatabase($this->tenant))->handle();
    (new MigrateDatabase($this->tenant))->handle();
    $job = (new SeedDatabase($this->tenant));

    expect(fn () => $job->handle())->toThrow(BindingResolutionException::class);

    File::delete(database_path($this->tenant->getDatabaseName().'.sqlite'));
});

it('runs a custom seeder', function () {
    (new CreateDatabase($this->tenant))->handle();
    (new MigrateDatabase($this->tenant))->handle();

    try {
        $job = new SeedDatabase($this->tenant, TestSeeder::class);
        $job->handle();

        expect($job->displayName())->toBe(TestSeeder::class);
    } finally {
        File::delete(database_path($this->tenant->getDatabaseName().'.sqlite'));
    }
});

it('throws when a custom seeder does not exist', function () {
    $job = new SeedDatabase($this->tenant, 'Missing\\Seeder');

    expect(fn () => $job->handle())->toThrow(RuntimeException::class, 'does not exist');
});
