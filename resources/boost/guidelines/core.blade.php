## Glimmer Tenancy

Glimmer Tenancy extends `spatie/laravel-multitenancy` (`^4.4`) with opinionated multi-database tenancy, separate landlord and tenant routes, tenant-aware queues and commands, tenant event jobs, shared model synchronization, and additional tenant finders and switching tasks.

Requires PHP `^8.3` and Laravel `^12.0 || ^13.0`.

### Installation

```bash
composer require glimmer/tenancy
php artisan vendor:publish --provider="Glimmer\Tenancy\TenancyServiceProvider"
```

The package is auto-discovered. Configure `config/multitenancy.php` and use `Glimmer\Tenancy\Models\Tenant` or a subclass as the tenant model.

### Core rules

- Keep landlord migrations in `database/migrations` and tenant migrations in `database/migrations/tenant`.
- Choose a tenant finder that matches the URL: `DomainTenantFinder`, `SubDomainTenantFinder`, `DomainAndSubDomainTenantFinder`, or `PathTenantFinder` (tenant ID in the first path segment).
- Enable only the required classes in `switch_tenant_tasks`; the default config has all tasks commented out. `SwitchDatabaseConnectionTask` is the package’s multi-database task.
- `PrefixScoutTask` requires `laravel/scout`; `PrefixSpatiePermissionTask` requires `spatie/laravel-permission`. Do not enable tasks whose dependency is not installed.
- Keep landlord and tenant routes and data access separate. Use the package’s route groups instead of duplicating tenant context logic.
- Jobs are tenant-aware by default. Explicitly mark jobs that can run with or without a tenant using `Glimmer\Tenancy\Jobs\Concerns\MaybeTenantAware`.
- Tenant event jobs are configured under `tenant_events`, must extend `Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue`, and are not tenant-aware automatically.
- Commands that run for all tenants should use `Glimmer\Tenancy\Commands\Concerns\TenantAware` (or `MaybeTenantAware`) rather than reimplementing tenant iteration.
- Apply `IsSharedModel` only to models synchronized between landlord and tenant databases; synchronization requires a queue worker.
- When forcing tenant `migrate:fresh`, use `Context::add(\Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase::CONTEXT_KEY_MIGRATE_FRESH, true)` and verify the destructive behavior is intended.

When working on a focused tenancy feature, activate the installed `glimmer-tenancy-development` skill and read the relevant reference:

- `references/routing.md` — route files, route groups, finders, middleware, and access exceptions.
- `references/databases.md` — tenant model fields, switching tasks, migrations, and provisioning.
- `references/jobs.md` — tenant-aware jobs, tenant events, seeding, and shared model synchronization.
- `references/commands.md` — tenant-aware commands and `tenants:artisan` behavior.
