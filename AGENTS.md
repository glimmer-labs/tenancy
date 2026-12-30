# AGENTS.md

Laravel package (`glimmer/tenancy`) extending `spatie/laravel-multitenancy`; not a standalone app.
Source lives in `src/` (`Glimmer\Tenancy\`), tests in `tests/`, factories in `database/factories/`.

## Commands

- Run tests: `composer test` (or `./vendor/bin/pest`)
- Single test: `./vendor/bin/pest tests/Unit/Tasks/PrefixScoutTest.php` or `./vendor/bin/pest --filter="test name"`
- Format: `composer lint` (Laravel Pint; no `pint.json`, uses default preset).
- Static analysis: `composer analyse` (Larastan/PHPStan, config in `phpstan.neon`).
- If factory classes are missing (`Glimmer\Tenancy\Database\Factories\...`), run `composer dump-autoload`.

## Test environment

- Pest + Orchestra Testbench; `tests/TestCase.php` boots Spatie + package providers and loads both `database/migrations` and `tests/Stubs/database/migrations` with `RefreshDatabase` (SQLite `testing`).
- `tests/TestCase.php` sets `multitenancy.routes_prefix` to `../../../../` so `TenancyServiceProvider` finds this repo's route files from Testbench's vendor skeleton; keep it when writing route tests.
- Stub commands are registered via `Artisan::starting` in `TestCase::bootCommands()`.

## Architecture and gotchas

- `TenancyServiceProvider` merges `config/multitenancy.php`, publishes config/routes/factories/migrations, replaces Spatie's `tenants:artisan` command, and auto-registers `routes/landlord.php` / `routes/tenant.php` as `landlord.*` / `tenant.*` when `multitenancy.use_default_routes_groups` is true.
- Tenant route prefix `{tenant}` is added only when `multitenancy.tenant_finder` equals `PathTenantFinder::class`. The actual finder class is `Glimmer\Tenancy\TenantFinders\PathTenantFinder` (the config comment and test filename still say `PathParameter...`, which is stale).
- `TenantEventsServiceProvider` is registered from `TenancyServiceProvider::boot()` and wires `multitenancy.tenant_events` jobs extending `TenantEventQueue`; the optional `catch` handler must implement `EventExceptionHandler`.
- `Tenant` uses non-incrementing string/UUID keys, soft deletes, and casts `hosts`/`connection_config` to collections. Its default database name is `strtolower(config('app.name')).'_'.$id` unless `connection_config.database` is set.
- Landlord migrations belong in `database/migrations`, tenant migrations in `database/migrations/tenant`.
- Compatibility: PHP `^8.3` (required by `spatie/laravel-multitenancy` ^4.4) and Laravel 12/13; CI tests PHP 8.3–8.6 and both lowest/highest dependency sets (PHP 8.6 is tested with Laravel 13 because Laravel 12's Symfony 7 / Pest 4 toolchain cannot resolve on PHP 8.6). Avoid syntax or framework APIs unavailable in those versions.
- User-facing docs live in `README.md` and `resources/boost/guidelines/core.blade.php`.
