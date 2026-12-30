<?php

use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tasks\PrefixFilesystemTask;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();

    $this->anotherTenant = Tenant::factory()->create();

    Config::set('multitenancy.switch_tenant_tasks', [PrefixFilesystemTask::class]);
});

test('switch prefixes local disk', function () {
    $disk = Storage::disk('local');

    $this->tenant->makeCurrent();

    expect(rtrim(Storage::disk('local')->path(''), '/\\'))
        ->toBe(rtrim($disk->path($this->tenant->getKey().'/'), '/\\'));
});

test('switching tenant will switch disk prefixes', function () {
    $disk = Storage::disk('public');

    $this->tenant->makeCurrent();

    expect(rtrim(Storage::disk('public')->path(''), '/\\'))
        ->toBe(rtrim($disk->path($this->tenant->getKey().'/'), '/\\'));

    $this->anotherTenant->makeCurrent();

    expect(rtrim(Storage::disk('public')->path(''), '/\\'))
        ->toBe(rtrim($disk->path($this->anotherTenant->getKey().'/'), '/\\'));

    $this->tenant->forgetCurrent();

    expect(rtrim(Storage::disk('public')->path(''), '/\\'))
        ->toBe(rtrim($disk->path(''), '/\\'));
});

test('preserves existing disk prefixes and restores storage path', function () {
    $originalStorage = storage_path();
    Config::set('filesystems.disks.local.prefix', 'base');

    $task = new PrefixFilesystemTask;

    try {
        $task->makeCurrent($this->tenant);

        expect(Config::get('filesystems.disks.local.prefix'))->toBe('base/'.$this->tenant->getKey())
            ->and(storage_path())->toBe($originalStorage.'/'.$this->tenant->getKey());

        $task->forgetCurrent();

        expect(Config::get('filesystems.disks.local.prefix'))->toBe('base')
            ->and(storage_path())->toBe($originalStorage);
    } finally {
        $task->forgetCurrent();
        App::useStoragePath($originalStorage);
    }
});

test('prefixes disks added after the task is constructed', function () {
    $task = new PrefixFilesystemTask;

    Config::set('filesystems.disks.dynamic', [
        'driver' => 'local',
        'root' => storage_path('app/dynamic'),
    ]);

    $task->makeCurrent($this->tenant);
    expect(Config::get('filesystems.disks.dynamic.prefix'))->toBe('/'.$this->tenant->getKey());

    Config::set('filesystems.disks.late', [
        'driver' => 'local',
        'root' => storage_path('app/late'),
    ]);

    $task->forgetCurrent();

    expect(Config::get('filesystems.disks.dynamic.prefix'))->toBe('')
        ->and(Config::get('filesystems.disks.late.prefix'))->toBe('');
});
