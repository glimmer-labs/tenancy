<?php

use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tasks\SwitchDatabaseConnectionTask;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\assertDatabaseEmpty;

beforeEach(function () {
    $this->tenant = Tenant::factory()->make();
});

it('migrates tenant database', function () {
    (new CreateDatabase($this->tenant))->handle();
    $job = (new MigrateDatabase($this->tenant));

    $job->handle();

    assertDatabaseEmpty('users');

    File::delete(database_path($this->tenant->getDatabaseName().'.sqlite'));
});

it('detects an existing migrated database only when the fresh context is set', function () {
    Config::set('multitenancy.switch_tenant_tasks', [SwitchDatabaseConnectionTask::class]);

    (new CreateDatabase($this->tenant))->handle();
    (new MigrateDatabase($this->tenant))->handle();

    $job = new MigrateDatabase($this->tenant);

    try {
        expect($job->shouldUseMigrateFresh())->toBeFalse()
            ->and($job->databaseExists())->toBeFalse();

        Context::add('migrate:fresh', true);

        expect($job->shouldUseMigrateFresh())->toBeTrue()
            ->and($job->databaseExists())->toBeTrue();
    } finally {
        Context::forget('migrate:fresh');
        File::delete(database_path($this->tenant->getDatabaseName().'.sqlite'));
    }
});
