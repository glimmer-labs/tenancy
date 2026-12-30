<?php

use Glimmer\Tenancy\Exceptions\SerializableClosureIsNotMaybeTenantAware;
use Glimmer\Tenancy\Jobs\TenantEvents\SeedDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Tasks\SwitchDatabaseConnectionTask;
use Glimmer\Tenancy\Tests\Stubs\Seeders\AnotherTestSeeder;
use Glimmer\Tenancy\Tests\Stubs\Seeders\ChainSeeder;
use Glimmer\Tenancy\Tests\Stubs\Seeders\TestSeeder;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Laravel\SerializableClosure\SerializableClosure;
use Spatie\Multitenancy\Exceptions\NoCurrentTenant;

beforeEach(function () {
    $this->testClass = new ChainSeeder;
    $this->tenant = Tenant::factory()->create();

    Config::set('multitenancy.switch_tenant_tasks', [SwitchDatabaseConnectionTask::class]);
    Config::set('multitenancy.maybe_tenant_aware_jobs', [SerializableClosure::class]);

    $this->tenant->makeCurrent();
});

afterEach(function () {
    Tenant::forgetCurrent();
});

it('can chain a single seeder', function () {
    $this->testClass->chain(TestSeeder::class);

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');
    $jobsArray = $jobs->getValue($this->testClass);

    expect($jobsArray)->toHaveCount(1)
        ->and($jobsArray[0])->toBeInstanceOf(SeedDatabase::class)
        ->and($jobsArray[0]->seeder)->toBe(TestSeeder::class);
});

it('can chain multiple seeders as an array', function () {
    $this->testClass->chain([TestSeeder::class, AnotherTestSeeder::class]);

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');
    $jobsArray = $jobs->getValue($this->testClass);

    expect($jobsArray)->toHaveCount(2)
        ->and($jobsArray[0])->toBeInstanceOf(SeedDatabase::class)
        ->and($jobsArray[0]->seeder)->toBe(TestSeeder::class)
        ->and($jobsArray[1])->toBeInstanceOf(SeedDatabase::class)
        ->and($jobsArray[1]->seeder)->toBe(AnotherTestSeeder::class);
});

it('can chain a closure', function () {
    $closure = function () {
        // Test closure
    };

    $this->testClass->chain([$closure]);

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');
    $jobsArray = $jobs->getValue($this->testClass);

    expect($jobsArray)->toHaveCount(1)
        ->and($jobsArray[0])->toBeCallable();
});

it('throws exception when SerializableClosure is not registered as maybe tenant aware', function () {
    Config::set('multitenancy.maybe_tenant_aware_jobs', []);

    $closure = function () {
        // Test closure
    };

    expect(fn () => $this->testClass->chain([$closure]))
        ->toThrow(SerializableClosureIsNotMaybeTenantAware::class);
});

it('throws when chaining without a current tenant', function () {
    Tenant::forgetCurrent();

    expect(fn () => $this->testClass->chain(TestSeeder::class))
        ->toThrow(NoCurrentTenant::class);
});

it('throws for invalid seeder definitions', function () {
    expect(fn () => $this->testClass->chain('Missing\\Seeder'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->testClass->chain([Tenant::class]))
        ->toThrow(InvalidArgumentException::class);
});

it('throws when chaining a closure without a current tenant', function () {
    Tenant::forgetCurrent();

    expect(fn () => $this->testClass->chain(function () {}))
        ->toThrow(NoCurrentTenant::class);
});

it('can chain in multiple calls and preserves order', function () {
    $this->testClass->chain(TestSeeder::class);
    $this->testClass->chain([AnotherTestSeeder::class]);

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');
    $jobsArray = $jobs->getValue($this->testClass);

    expect($jobsArray)->toHaveCount(2)
        ->and($jobsArray[0]->seeder)->toBe(TestSeeder::class)
        ->and($jobsArray[1]->seeder)->toBe(AnotherTestSeeder::class);
});

it('does nothing when chaining an empty array without a current tenant', function () {
    Tenant::forgetCurrent();

    expect(fn () => $this->testClass->chain([]))->not->toThrow(NoCurrentTenant::class);

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');

    expect($jobs->getValue($this->testClass))->toBe([]);
});

it('executes a chained closure in its captured tenant context', function () {
    $originalTenant = $this->tenant;

    $this->testClass->chain(function () {
        return Tenant::current()?->getKey();
    });

    $jobs = (new ReflectionClass($this->testClass))->getProperty('jobs');
    $closure = $jobs->getValue($this->testClass)[0];

    $otherTenant = Tenant::factory()->create()->makeCurrent();

    expect($closure())->toBe($originalTenant->getKey())
        ->and(Tenant::current()?->getKey())->toBe($otherTenant->getKey());
});

it('dispatches chained seeders under the landlord context and restores the current tenant', function () {
    Queue::fake();

    $this->testClass->chain([TestSeeder::class, AnotherTestSeeder::class]);
    $this->testClass->dispatchSeeders();

    expect(Tenant::current()?->getKey())->toBe($this->tenant->getKey());

    Queue::assertPushedWithChain(SeedDatabase::class, [SeedDatabase::class]);
});

it('does not dispatch anything when no seeders were chained', function () {
    Queue::fake();

    expect(fn () => $this->testClass->dispatchSeeders())->not->toThrow(Throwable::class);

    Queue::assertNothingPushed();
    expect(Tenant::current()?->getKey())->toBe($this->tenant->getKey());
});

it('restores the current tenant when dispatching seeders fails', function () {
    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('chain')->andThrow(new RuntimeException('Dispatch failed'));

    Bus::swap($dispatcher);

    $this->testClass->chain(TestSeeder::class);

    expect(fn () => $this->testClass->dispatchSeeders())->toThrow(RuntimeException::class, 'Dispatch failed')
        ->and(Tenant::current()?->getKey())->toBe($this->tenant->getKey());
});
