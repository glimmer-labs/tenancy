<?php

use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Models\Tenant;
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
