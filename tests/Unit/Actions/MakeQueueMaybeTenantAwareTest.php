<?php

use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tests\Stubs\Jobs\MaybeTenantAwareJob;
use Glimmer\Tenancy\Tests\Stubs\Jobs\ModelRestoringJob;
use Glimmer\Tenancy\Tests\Stubs\Jobs\NotTenantAwareJob;
use Glimmer\Tenancy\Tests\Stubs\Jobs\TenantAwareJob;
use Glimmer\Tenancy\Tests\Stubs\Jobs\UnserializeGuardJob;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobRetryRequested;
use Illuminate\Support\Facades\Queue;
use Spatie\Multitenancy\Exceptions\CurrentTenantCouldNotBeDeterminedInTenantAwareJob;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    Config::set('multitenancy.queues_are_tenant_aware_by_default', false);
});

it("doesn't throw an exception on TenantAware job if tenant is provided", function () {
    $this->tenant->makeCurrent();
    expect(fn () => TenantAwareJob::dispatch())
        ->not->toThrow(CurrentTenantCouldNotBeDeterminedInTenantAwareJob::class);
});

it('does throw an exception on TenantAware job when tenant is not provided', function () {
    expect(fn () => TenantAwareJob::dispatch())
        ->toThrow(CurrentTenantCouldNotBeDeterminedInTenantAwareJob::class);
});

it("does throw an exception when Tenant doesn't exists", function () {
    $this->tenant->makeCurrent();
    $this->tenant->delete();

    expect(fn () => TenantAwareJob::dispatch())
        ->toThrow(CurrentTenantCouldNotBeDeterminedInTenantAwareJob::class);
});

it('executes MaybeTenantAware job without a tenant', function () {
    MaybeTenantAwareJob::$handled = false;
    MaybeTenantAwareJob::dispatch();

    $this->artisan('queue:work --once')->assertExitCode(0);

    expect(MaybeTenantAwareJob::$handled)->toBeTrue();
});

it('executes MaybeTenantAware job with the current tenant', closure: function () {
    $this->tenant->makeCurrent();

    MaybeTenantAwareJob::$handled = false;
    MaybeTenantAwareJob::dispatch();

    Tenant::forgetCurrent();

    $this->artisan('queue:work --once')->assertExitCode(0);

    expect(MaybeTenantAwareJob::$handled)
        ->toBeTrue()
        ->and($this->tenant->refresh()->name)
        ->toBe('MaybeTenantAwareJob executed');
});

it('restores the dispatching tenant after a sync maybe tenant aware job without a tenant', function () {
    Config::set('queue.default', 'sync');

    $this->tenant->makeCurrent();

    MaybeTenantAwareJob::$handled = false;

    app(Dispatcher::class)->dispatch(new MaybeTenantAwareJob);

    expect(MaybeTenantAwareJob::$handled)->toBeTrue()
        ->and(Tenant::current()?->getKey())->toBe($this->tenant->getKey());
});

it('classifies legacy payloads without throwing', function () {
    $this->tenant->makeCurrent();

    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([
        'job' => NotTenantAwareJob::class.'@handle',
        'data' => [],
    ]);
    $job->shouldReceive('resolveName')->andReturn('TestJob');
    $job->shouldReceive('delete')->never();

    event(new JobProcessing('database', $job));

    expect(Tenant::checkCurrent())->toBeFalse();

    event(new JobProcessed('database', $job));

    expect(Tenant::current()?->getKey())->toBe($this->tenant->getKey());
});

it('allows legacy maybe tenant aware payloads to run without a tenant', function () {
    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([
        'job' => MaybeTenantAwareJob::class.'@handle',
        'data' => [],
    ]);
    $job->shouldReceive('resolveName')->andReturn('TestJob');
    $job->shouldReceive('delete')->never();

    event(new JobProcessing('database', $job));

    expect(Tenant::checkCurrent())->toBeFalse();

    event(new JobProcessed('database', $job));
});

it('classifies jobs from the payload class name without deserializing them', function () {
    $this->tenant->makeCurrent();

    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [
            'commandName' => UnserializeGuardJob::class,
            'command' => serialize(new UnserializeGuardJob),
        ],
        'illuminate:log:context' => [
            'data' => [
                'tenantId' => serialize($this->tenant->getKey()),
            ],
        ],
    ]);

    event(new JobProcessing('database', $job));

    expect(Tenant::current()?->getKey())->toBe($this->tenant->getKey());

    event(new JobProcessed('database', $job));
});

it('resolves the tenant from the retry payload context', function () {
    $tenant = Tenant::factory()->create();

    $payload = [
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [
            'commandName' => TenantAwareJob::class,
            'command' => serialize(new TenantAwareJob),
        ],
        'illuminate:log:context' => [
            'data' => [
                'tenantId' => serialize($tenant->getKey()),
            ],
        ],
    ];

    $job = new class($payload)
    {
        public string $payload;

        public function __construct(array $payload)
        {
            $this->payload = json_encode($payload);
        }
    };

    event(new JobRetryRequested($job));

    expect(Tenant::current()?->getKey())->toBe($tenant->getKey());

    event(new CommandFinished('queue:retry', new ArrayInput([]), new NullOutput, 0));

    expect(Tenant::checkCurrent())->toBeFalse();
});

it('never deletes a maybe tenant aware job when its tenant cannot be found', function () {
    $this->tenant->makeCurrent();
    $this->tenant->delete();

    $job = Mockery::mock(QueueJobContract::class);
    $job->shouldReceive('payload')->andReturn([
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [
            'commandName' => MaybeTenantAwareJob::class,
            'command' => serialize(new MaybeTenantAwareJob),
        ],
        'illuminate:log:context' => [
            'data' => [
                'tenantId' => serialize($this->tenant->getKey()),
            ],
        ],
    ]);
    $job->shouldReceive('resolveName')->andReturn('TestJob');
    $job->shouldReceive('delete')->never();

    event(new JobProcessing('database', $job));

    expect(Tenant::checkCurrent())->toBeFalse();

    event(new JobProcessed('database', $job));
});

it('honors missing model deletion for tenant aware jobs', function () {
    Config::set('queue.default', 'database');
    Config::set('queue.failed.driver', 'null');

    $tenant = Tenant::factory()->create();
    $model = Tenant::factory()->create();

    $tenant->makeCurrent();

    ModelRestoringJob::$handled = false;
    app(Dispatcher::class)->dispatch(new ModelRestoringJob($model));

    Tenant::forgetCurrent();
    $model->forceDelete();

    $this->artisan('queue:work --once --tries=1')->assertExitCode(0);

    expect(ModelRestoringJob::$handled)->toBeFalse()
        ->and(Queue::size())->toBe(0);
});

it('treats a null maybe tenant aware jobs config as empty', function () {
    Config::set('multitenancy.maybe_tenant_aware_jobs', null);
    Config::set('queue.default', 'sync');

    $this->tenant->makeCurrent();

    MaybeTenantAwareJob::$handled = false;

    app(Dispatcher::class)->dispatch(new MaybeTenantAwareJob);

    expect(MaybeTenantAwareJob::$handled)->toBeTrue();
});
