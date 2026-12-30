<?php

namespace Glimmer\Tenancy\Commands\Concerns;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Spatie\Multitenancy\Concerns\UsesMultitenancyConfig;
use Spatie\Multitenancy\Contracts\IsTenant;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * @mixin Command
 */
trait IsTenantAware
{
    use UsesMultitenancyConfig;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tenants = Arr::wrap($this->option('tenant'));

        $tenantQuery = app(IsTenant::class)::query()
            ->when(! blank($tenants), function ($query) use ($tenants) {
                collect($this->getTenantArtisanSearchFields())
                    ->each(fn ($field) => $query->orWhereIn($field, $tenants));
            });

        if ($tenantQuery->count() === 0) {
            if (blank($tenants)) {
                $this->warn('No tenants found, skipping.');

                return self::SUCCESS;
            }

            $this->error('No tenant(s) found.');

            return self::FAILURE;
        }

        $this->info('Glimmer Tenancy aware command');

        $continueOnError = $this->hasOption('continue-on-error') && $this->option('continue-on-error');

        $tenantDriver = Config::get('database.connections.'.app(IsTenant::class)->getConnectionName().'.driver');

        return $tenantQuery
            ->when($tenantDriver == 'sqlite', fn ($q) => $q->get(), fn ($q) => $q->cursor())
            ->map(function (IsTenant $tenant) use ($continueOnError) {
                $originalCurrentTenant = $tenant::current();

                try {
                    return $tenant->execute(fn () => (int) $this->laravel->call([$this, 'handle']));
                } catch (Throwable $exception) {
                    if (! $continueOnError) {
                        throw $exception;
                    }

                    report($exception);

                    $originalCurrentTenant
                        ? $originalCurrentTenant->makeCurrent()
                        : $tenant::forgetCurrent();

                    $this->error("Tenant (id: {$tenant->getKey()}) failed: {$exception->getMessage()}");

                    return self::FAILURE;
                }
            })
            ->reduce(
                fn (int $exitCode, int $tenantExitCode) => $continueOnError
                    ? (int) ($exitCode !== self::SUCCESS || $tenantExitCode !== self::SUCCESS)
                    : $exitCode + $tenantExitCode,
                self::SUCCESS
            );
    }
}
