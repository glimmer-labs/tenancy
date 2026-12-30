# Commands

## Tenant-aware command traits

Use `Glimmer\Tenancy\Commands\Concerns\TenantAware` (or `IsTenantAware`) for commands that run once per tenant. Include a `{--tenant=*}` option in the command signature when tenant filtering is needed:

```php
use Glimmer\Tenancy\Commands\Concerns\TenantAware;
use Illuminate\Console\Command;

class SyncCommand extends Command
{
    use TenantAware;

    protected $signature = 'app:sync {--tenant=*} {--continue-on-error}';

    public function handle(): int
    {
        // Runs once for each selected tenant.
        return self::SUCCESS;
    }
}
```

Behavior:

- Tenant queries use `get()` on SQLite and `cursor()` on other drivers to avoid SQLite lock issues.
- With no `--tenant` filter and no tenants, the command warns and returns success. An explicit filter that matches no tenants returns `Command::FAILURE`.
- `--continue-on-error` is only honored when the command declares that option. It reports failures, restores the previous tenant context, continues remaining tenants, and exits nonzero if any tenant fails.
- `Glimmer\Tenancy\Commands\Concerns\MaybeTenantAware` extends this behavior: provide `--tenant=null` to run without tenant context, or answer the `landlord` / `tenants` prompt when no tenant filter is given.

## tenants:artisan

The package replaces Spatie's `tenants:artisan` command with a SQLite-safe implementation that propagates inner command exit codes:

```bash
php artisan tenants:artisan "migrate --path=database/migrations/tenant"
php artisan tenants:artisan "migrate --force" --tenant=acme
php artisan tenants:artisan "migrate --force" --continue-on-error
```

`--tenant` values are matched using `multitenancy.tenant_artisan_search_fields` (defaults to `id`). `--continue-on-error` continues with remaining tenants and returns a nonzero exit code if any tenant command fails.
