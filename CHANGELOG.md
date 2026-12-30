# Changelog

All notable changes to `glimmer/tenancy` are documented in this file.

The package is currently in development and has no stable release yet. Changes are collected under `Unreleased` until the first stable release is ready.

## [Unreleased]

### Added

- Opinionated Laravel multitenancy extension built on `spatie/laravel-multitenancy` `^4.4`.
- `Glimmer\Tenancy\Models\Tenant` with automatic UUIDv7 string keys, soft deletes, `hosts`/`connection_config` collection casts, and tenant database name resolution.
- `SwitchDatabaseConnectionTask` for per-tenant database connections, per-tenant connection overrides, SQLite path normalization, queue connection switching, and Octane connection prewarming.
- `PrefixFilesystemTask`, `PrefixScoutTask`, and `PrefixSpatiePermissionTask` tenant switching tasks.
- Domain, subdomain, combined domain/subdomain, and path tenant finders.
- Automatic landlord/tenant route registration, `TenancyRoute` facade, `ForbidsTenant`, `EnsureNoTenantSession`, and `LandlordTenantException` redirect helper.
- `MakeQueueMaybeTenantAwareAction` and `MaybeTenantAware` job support, including legacy payload handling, retry tenant resolution, tenant context restoration, and missing model deletion support.
- `TenantEventsServiceProvider`, `TenantEventQueue`, `EventExceptionHandler`, and tenant event jobs for database creation, migration, and seeding.
- `CreateDatabase` support for SQLite, MySQL, PostgreSQL, and SQL Server with tenant connection selection and quoted identifiers.
- `MigrateDatabase::CONTEXT_KEY_MIGRATE_FRESH` for opting into `migrate:fresh` on existing tenant databases.
- `ChainSeeding` trait with seeder validation, closure support, empty-chain handling, and tenant context restoration.
- Tenant-aware command traits with SQLite query handling, exit-code handling, and `--continue-on-error` support.
- `IsSharedModel` and `SynchronizeSharedModel` for landlord/tenant shared model synchronization.
- Automated tests, Larastan/PHPStan static analysis, Pint style checks, and MySQL/PostgreSQL service container tests in CI.

### Changed

- Updated minimum requirements to PHP `^8.3` and Laravel `^12.0 || ^13.0` to match `spatie/laravel-multitenancy` `^4.4`.
- Allowed Pest 4 or 5 and Pest Laravel plugin 4 or 5 so development dependencies resolve across PHP 8.3–8.6; Pest 3 is no longer supported since PHP 8.2 is not supported.
- `tenants:artisan` now propagates inner command exit codes and supports `--continue-on-error`.
- Commands using the package traits now return failure for explicitly selected missing tenants and succeed with a skip message when no tenants exist and no filter was given.
- Tenant event listener registration is idempotent for unchanged config and replaces listeners when the configured event chain changes.
- `MigrateDatabase` now reports migration failures via nonzero exit codes and checks the migrations table when deciding whether to use `migrate:fresh`.
- Replaced the deprecated internal `databaseExists()` method with `shouldUseMigrateFresh()`.

### Fixed

- Restore original Scout database and prefix configuration when forgetting a tenant.
- Generate tenant UUIDs when no tenant ID is provided and preserve explicitly provided IDs.
- Use the configured tenant database connection and quote database identifiers during creation.
- Normalize SQLite database paths consistently and avoid duplicate `.sqlite` suffixes.
- Validate database connections before reading their configuration.
- Fail tenant database migration and seeding jobs when Artisan exits nonzero.
- Validate tenant event job and catch handler classes instead of silently ignoring invalid configuration.
- Avoid duplicate tenant event listeners when the provider boots repeatedly.
- Validate chained seeder definitions and require a current tenant when chaining.
- Restore tenant context if dispatching a seeder chain fails.
- Handle filesystem disks added after `PrefixFilesystemTask` construction and preserve existing disk prefixes.
- Tolerate null queue awareness configuration values.
- Fix the default tenant factory namespace reference.
