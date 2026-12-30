# Glimmer Tenancy

An opinionated extension package for [spatie/laravel-multitenancy](https://github.com/spatie/laravel-multitenancy) with multi-database tenancy, tenant-aware routing, queues, commands, and provisioning utilities.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/glimmer/tenancy?style=flat-square)](https://packagist.org/packages/glimmer/tenancy)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/laravel-glimmer/tenancy/tests.yml?branch=main&label=Tests&style=flat-square)](https://github.com/laravel-glimmer/tenancy/actions/workflows/tests.yml?query=branch%3Amain)
[![Laravel Octane Compatibility](https://img.shields.io/badge/Laravel%20Octane-Compatible-success?style=flat&logo=laravel)](https://laravel.com/docs/13.x/octane)

Because this package builds on Spatie's package, it retains most of its concepts and configuration. Review Spatie's documentation first if you are new to Laravel multitenancy.

## Requirements

- PHP `^8.3`
- Laravel `^12.0 || ^13.0`
- `spatie/laravel-multitenancy` `^4.4.0`

Optional packages:

- `laravel/scout` for `PrefixScoutTask`
- `spatie/laravel-permission` for `PrefixSpatiePermissionTask`

## Installation

```bash
composer require glimmer/tenancy
```

Publish the package config, routes, factories, and migrations:

```bash
php artisan vendor:publish --provider="Glimmer\Tenancy\TenancyServiceProvider"
```

The package is auto-discovered through `Glimmer\Tenancy\TenancyServiceProvider`.

## Configuration

The package provides sensible defaults in `config/multitenancy.php`, but you must choose a tenant finder and enable the switching tasks you want:

```php
use Glimmer\Tenancy\Tasks\PrefixFilesystemTask;
use Glimmer\Tenancy\Tasks\PrefixScoutTask;
use Glimmer\Tenancy\Tasks\PrefixSpatiePermissionTask;
use Glimmer\Tenancy\Tasks\SwitchDatabaseConnectionTask;
use Glimmer\Tenancy\TenantFinders\DomainTenantFinder;

return [
    'tenant_finder' => DomainTenantFinder::class,

    'switch_tenant_tasks' => [
        SwitchDatabaseConnectionTask::class,
        // PrefixFilesystemTask::class,
        // PrefixScoutTask::class,
        // PrefixSpatiePermissionTask::class,
    ],

    // ...
];
```

Only enable tasks whose dependencies are installed and whose behavior you need. `SwitchDatabaseConnectionTask` is the package's replacement for Spatie's `SwitchTenantDatabaseTask`.

## Tenant Model and Migrations

The default tenant model is `Glimmer\Tenancy\Models\Tenant`. It extends Spatie's tenant model and adds:

- Automatic UUIDv7 string keys when no `id` is supplied
- Soft deletes
- `hosts` and `connection_config` collection casts
- Database name resolution through `getDatabaseName()`

The published `tenants` migration defines the expected columns:

- `id` — string primary key
- `name`
- `hosts` — JSON list of domains or subdomains
- `database_connection` — optional connection name override
- `connection_config` — optional JSON connection config overrides
- timestamps and soft deletes

By default, a tenant database name is derived from the application name and tenant ID. Set `connection_config['database']` to override it:

```php
$tenant = Tenant::create([
    'name' => 'Acme',
    'hosts' => ['acme.example.com'],
    'connection_config' => [
        'database' => 'acme_tenant',
    ],
]);
```

Keep landlord migrations in `database/migrations` and tenant migrations in `database/migrations/tenant`.

```bash
# Landlord database
php artisan migrate

# All tenant databases
php artisan tenants:artisan "migrate --path=database/migrations/tenant"
```

## Tenant Switching Tasks

### Database

`SwitchDatabaseConnectionTask` creates a dedicated connection per tenant using the landlord default connection and dynamically switches the default database connection. Configure it per tenant with:

- `database_connection` — choose a different base connection
- `connection_config` — override any connection configuration value
- `connection_config['database']` — override the derived database name

SQLite database paths are normalized automatically, and database queue connections with a `null` connection are pointed at the landlord connection when switching tenants.

### Filesystem, Scout, and Permissions

- `PrefixFilesystemTask` — prefixes all filesystem disks and the Laravel storage path with the tenant key.
- `PrefixScoutTask` — sets `scout.database` to the tenant key and prefixes `scout.prefix` with the tenant key. Restores the original Scout configuration when forgetting the tenant.
- `PrefixSpatiePermissionTask` — prefixes the Spatie Permission cache key and registrar cache key with the tenant key.

Spatie's own tasks such as `PrefixCacheTask`, `SwitchRouteCacheTask`, and `ForgetScopedInstancesTask` remain available as well. Use `SwitchRouteCacheTask` carefully in long-running workers; see Spatie's documentation for its constraints.

## Tenant Finders

- `DomainTenantFinder` — matches the complete request domain against the tenant's `hosts` array.
- `SubDomainTenantFinder` — matches the first request subdomain against the tenant's `hosts` array.
- `DomainAndSubDomainTenantFinder` — tries domain matching, then subdomain matching.
- `PathTenantFinder` — extracts the tenant ID from the first URL segment.

The `hosts` array may contain complete domains or subdomains. Configure the finder with `multitenancy.tenant_finder`.

## Routing and Middleware

When `use_default_routes_groups` is enabled, the package automatically loads:

- `routes/landlord.php` with `landlord.` route name prefix and `web`, `ForbidsTenant`, `EnsureNoTenantSession` middleware.
- `routes/tenant.php` with `tenant.` route name prefix and `web`, `NeedsTenant`, `EnsureValidTenantSession` middleware.

When using `PathTenantFinder`, tenant routes automatically receive the `{tenant}` prefix. If auto-registration is disabled, register the groups manually:

```php
use Glimmer\Tenancy\Facades\TenancyRoute;
use Illuminate\Support\Facades\Route;

TenancyRoute::landlord()->group(function () {
    Route::get('/dashboard', fn () => 'Landlord dashboard')->name('dashboard');
});

TenancyRoute::tenant()->group(function () {
    Route::get('/home', fn () => 'Tenant home')->name('home');
});
```

### Middleware behavior

- `ForbidsTenant` — throws `TenantIsForbidden` when a tenant is current on a landlord route.
- `EnsureNoTenantSession` — prevents a tenant session from being used on landlord routes. With `PathTenantFinder`, an unauthenticated request has its session flushed and refreshed, while an authenticated request receives `401`. Other finders receive `401` directly.

## Queues and Jobs

Queues are tenant-aware by default. The configured queue action is `MakeQueueMaybeTenantAwareAction`, which extends Spatie's action with `MaybeTenantAware` support.

Mark a job as maybe tenant-aware when it should run in either tenant or landlord context:

```php
use Glimmer\Tenancy\Jobs\Concerns\MaybeTenantAware;

final class RebuildReport implements MaybeTenantAware
{
    public function handle(): void
    {
        // Runs with the current tenant if available, otherwise as landlord.
    }
}
```

If a maybe tenant-aware job has no tenant context or its tenant no longer exists, it still runs without a tenant instead of being deleted. Regular tenant-aware jobs continue to fail and be deleted when no tenant can be determined.

You can also classify third-party jobs through config:

```php
'tenant_aware_jobs' => [/* ... */],
'not_tenant_aware_jobs' => [/* ... */],
'maybe_tenant_aware_jobs' => [/* ... */],
```

The action also supports legacy string queue payloads, tenant resolution during `queue:retry`, missing-model deletion policies, and restores the previously current tenant after a job completes.

## Tenant Events

Tenant events are registered automatically by `TenantEventsServiceProvider` for `multitenancy.tenant_model`. Configure chained jobs under `tenant_events`:

```php
use Glimmer\Tenancy\Jobs\Concerns\EventExceptionHandler;
use Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase;
use Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase;
use Glimmer\Tenancy\Jobs\TenantEvents\SeedDatabase;

'tenant_events' => [
    'created' => [
        CreateDatabase::class,
        MigrateDatabase::class,
        SeedDatabase::class,
        // 'catch' => MyExceptionHandler::class,
    ],
],
```

- Event jobs must extend `Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue`. They receive the affected tenant as `$tenant` and are not tenant-aware automatically.
- `catch` handlers must implement `Glimmer\Tenancy\Jobs\Concerns\EventExceptionHandler`.
- Invalid job or catch classes fail fast during provider boot.
- `CreateDatabase` creates the tenant database using the configured database connection and properly quotes identifiers.
- `MigrateDatabase` runs migrations from `database/migrations/tenant`. To force `migrate:fresh` when a tenant database already has a migrations table, add the context key first:

```php
use Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase;
use Illuminate\Support\Facades\Context;

Context::add(MigrateDatabase::CONTEXT_KEY_MIGRATE_FRESH, true);
```

- `SeedDatabase` runs tenant seeders. By default it uses `Database\Seeders\tenant\DatabaseSeeder` when that class exists, otherwise Laravel's default `db:seed` behavior. A custom seeder can be passed to the constructor: `new SeedDatabase($tenant, MySeeder::class)`.

## Seeder Utilities

`ChainSeeding` dispatches multiple seeders sequentially through the queue:

```php
use Glimmer\Tenancy\Models\Tenant;
use Glimmer\Tenancy\Traits\ChainSeeding;
use Illuminate\Database\Seeder;

class MySeeder extends Seeder
{
    use ChainSeeding;

    public function run(): void
    {
        $this->chain([
            FirstSeeder::class,
            SecondSeeder::class,
            fn () => Tenant::current()?->update(['seeded' => true]),
        ]);

        $this->dispatchSeeders();
    }
}
```

A single seeder class, array, or closure can be passed to `chain()`. Invalid seeder definitions and missing tenant context throw clear exceptions. `dispatchSeeders()` runs under the landlord context and restores the previous tenant afterward.

When using closures, register `SerializableClosure` as maybe tenant-aware:

```php
// config/multitenancy.php
'maybe_tenant_aware_jobs' => [
    // ...
    \Laravel\SerializableClosure\SerializableClosure::class,
],
```

## Commands

Glimmer provides tenant-aware command traits:

- `Glimmer\Tenancy\Commands\Concerns\TenantAware` / `IsTenantAware` — improves Spatie's `TenantAware` trait with SQLite-safe querying, exit-code handling, and `--continue-on-error` support.
- `Glimmer\Tenancy\Commands\Concerns\MaybeTenantAware` — lets a command run for tenants, or without a tenant context (landlord). Pass `--tenant=null` to force landlord execution or answer the prompt.

`tenants:artisan` is replaced by the package version and supports:

```bash
php artisan tenants:artisan "migrate --force --path=database/migrations/tenant"
php artisan tenants:artisan "migrate --force" --tenant=acme
php artisan tenants:artisan "migrate --force" --continue-on-error
```

`--continue-on-error` reports failures, continues with remaining tenants, and returns a non-zero exit code if any tenant command fails. Inner command exit codes are propagated.

## Shared Models

Apply `IsSharedModel` to models that must stay synchronized between the landlord and tenant databases:

```php
use Glimmer\Tenancy\Traits\IsSharedModel;

class Plan extends Model
{
    use IsSharedModel;
}
```

The trait dispatches a `SynchronizeSharedModel` job after save, delete, and restore operations. A queue worker is required, and the model should exist on every database where it needs to be synchronized.

## Exception Handling

To redirect `NoCurrentTenant` or `TenantIsForbidden` exceptions instead of returning a `500` response, configure the render callback in `bootstrap/app.php`:

```php
use Glimmer\Tenancy\Facades\LandlordTenantException;

return Application::configure(basePath: dirname(__DIR__))
    // ...
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(LandlordTenantException::redirect('your-route'));
    })->create();
```

## Octane

`SwitchDatabaseConnectionTask` pre-creates tenant connections when running under Laravel Octane, and the base multitenancy package handles Octane request lifecycle events. Long-running workers retain per-tenant connections, which trades a small amount of memory for fewer reconnections.

## Development

```bash
composer test      # Pest test suite
composer lint      # Laravel Pint
composer analyse   # Larastan / PHPStan
```

Real MySQL and PostgreSQL provisioning tests run in CI when these environment variables are configured: `TEST_MYSQL_HOST`, `TEST_PGSQL_HOST`, and their associated `_PORT`, `_DATABASE`, `_USERNAME`, and `_PASSWORD` variables. They are skipped locally when those variables are absent.
