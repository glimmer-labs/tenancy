# Databases

## Database layout

Keep landlord and tenant migrations separate:

```text
database/migrations/          # landlord database
database/migrations/tenant/   # tenant databases
```

Run migrations:

```bash
# Landlord database
php artisan migrate

# Existing tenant databases
php artisan tenants:artisan "migrate --path=database/migrations/tenant"
```

## Tenant model

Use `Glimmer\Tenancy\Models\Tenant` or extend it. The default model has string UUIDv7 keys (generated automatically when no ID is supplied), soft deletes, and collection casts for `hosts` and `connection_config`.

The expected tenant columns are `id`, `name`, `hosts`, `database_connection`, `connection_config`, timestamps, and `deleted_at`. By default, `getDatabaseName()` returns `strtolower(config('app.name')).'_'.$id` unless `connection_config['database']` is set.

## Switching tasks

Configure switching tasks in `config/multitenancy.php`. The package default leaves all tasks commented out, so explicitly enable the ones required by the application:

```php
'switch_tenant_tasks' => [
    \Glimmer\Tenancy\Tasks\SwitchDatabaseConnectionTask::class,
    // \Glimmer\Tenancy\Tasks\PrefixFilesystemTask::class,
    // \Glimmer\Tenancy\Tasks\PrefixScoutTask::class,
    // \Glimmer\Tenancy\Tasks\PrefixSpatiePermissionTask::class,
],
```

- `SwitchDatabaseConnectionTask` creates a tenant connection using the landlord default connection. Set `database_connection` on a tenant to choose a base driver and `connection_config` for per-tenant overrides. `connection_config['database']` overrides the derived database name. SQLite paths are normalized automatically, and database queue connections with a null connection are pointed at the landlord connection while a tenant is current.
- `PrefixFilesystemTask` prefixes all filesystem disk prefixes and the Laravel storage path with the tenant key. It preserves existing disk prefixes and disks added after task construction.
- `PrefixScoutTask` requires `laravel/scout`. It sets `scout.database` to the tenant key and prefixes `scout.prefix`; forgetting a tenant restores the original Scout config.
- `PrefixSpatiePermissionTask` requires `spatie/laravel-permission`. It prefixes the permission cache key and registrar cache key.

Spatie tasks such as `PrefixCacheTask`, `SwitchRouteCacheTask`, and `ForgetScopedInstancesTask` remain available. Use `SwitchRouteCacheTask` carefully with long-running workers and see Spatie's constraints.

## Provisioning on creation

Tenant event jobs are chained in `multitenancy.tenant_events` and receive the tenant as `$tenant`. Configure the standard database workflow under `created`:

```php
'tenant_events' => [
    'created' => [
        \Glimmer\Tenancy\Jobs\TenantEvents\CreateDatabase::class,
        \Glimmer\Tenancy\Jobs\TenantEvents\MigrateDatabase::class,
        \Glimmer\Tenancy\Jobs\TenantEvents\SeedDatabase::class,
    ],
],
```

- `CreateDatabase` uses the tenant's configured database connection and quotes database identifiers.
- `MigrateDatabase` runs `database/migrations/tenant`. To allow `migrate:fresh` when a migrations table already exists, add `Context::add(MigrateDatabase::CONTEXT_KEY_MIGRATE_FRESH, true)` first.
- `SeedDatabase` uses `Database\Seeders\tenant\DatabaseSeeder` when that class exists, otherwise Laravel's default seeder behavior. Pass a custom seeder to the constructor when needed.
- Invalid event jobs and catch handlers throw `InvalidArgumentException` during boot.
