# Jobs and shared models

## Tenant awareness

Jobs are tenant-aware by default when dispatched with a current tenant. The package configures `MakeQueueMaybeTenantAwareAction`, which extends Spatie's queue action and supports `MaybeTenantAware`.

A job that may run in either landlord or tenant context should implement `Glimmer\Tenancy\Jobs\Concerns\MaybeTenantAware`:

```php
use Glimmer\Tenancy\Jobs\Concerns\MaybeTenantAware;

final class RebuildReport implements MaybeTenantAware
{
    public function handle(): void
    {
        // Works with or without a current tenant.
    }
}
```

Behavior and configuration:

- Regular tenant-aware jobs fail and are deleted when no tenant can be determined.
- Maybe tenant-aware jobs run without a tenant instead of being deleted when no tenant is set or the tenant no longer exists.
- For third-party jobs that cannot implement an interface, configure classes in `tenant_aware_jobs`, `not_tenant_aware_jobs`, or `maybe_tenant_aware_jobs`.
- The action supports legacy string queue payloads, resolves tenant context during `queue:retry`, honors missing-model deletion policies, and restores the previously current tenant after job completion.

## Tenant events and seeding

Tenant event jobs are registered automatically by `TenantEventsServiceProvider` for `multitenancy.tenant_model` and chained from `multitenancy.tenant_events`. Jobs must extend `Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue`; they receive the affected tenant as `$tenant` and are not tenant-aware automatically. Optional `catch` handlers must implement `Glimmer\Tenancy\Jobs\Concerns\EventExceptionHandler`.

The service provider validates job classes, avoids duplicate listeners for unchanged config, and replaces listeners when the configured event chain changes.

Use `Glimmer\Tenancy\Traits\ChainSeeding` to dispatch multiple seeders in order. It accepts a seeder class string, an array, or a closure; queued closures require `Laravel\SerializableClosure\SerializableClosure::class` in `maybe_tenant_aware_jobs`. Chaining requires a current tenant and validates seeder classes. `dispatchSeeders()` runs under landlord context, skips empty chains, and restores the previous tenant even when dispatch fails.

## Shared models

Apply `Glimmer\Tenancy\Traits\IsSharedModel` to models synchronized between landlord and tenant databases. The trait dispatches `SynchronizeSharedModel` jobs after save, delete, and restore operations, so a working queue worker is required.

Test both landlord and tenant execution paths, especially for queued jobs and long-running workers such as Octane.
