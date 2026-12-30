<?php

namespace Glimmer\Tenancy\Traits;

use Closure;
use Glimmer\Tenancy\Exceptions\SerializableClosureIsNotMaybeTenantAware;
use Glimmer\Tenancy\Jobs\TenantEvents\SeedDatabase;
use Glimmer\Tenancy\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use Laravel\SerializableClosure\SerializableClosure;
use Spatie\Multitenancy\Exceptions\NoCurrentTenant;

trait ChainSeeding
{
    protected array $jobs = [];

    public function dispatchSeeders(): void
    {
        if ($this->jobs === []) {
            return;
        }

        $originalCurrentTenant = Tenant::current();

        Tenant::forgetCurrent();

        try {
            Bus::chain($this->jobs)->dispatch();
        } finally {
            $originalCurrentTenant?->makeCurrent();
        }
    }

    public function chain(string|array|Closure $seeders): void
    {
        foreach (Arr::wrap($seeders) as $seeder) {
            if ($seeder instanceof Closure) {
                $this->checkSerializableClosureInMaybeTenantAware();
                $tenant = $this->currentTenant();
                $this->jobs[] = fn () => $tenant->execute($seeder);
            } elseif (is_string($seeder) && class_exists($seeder) && is_subclass_of($seeder, Seeder::class)) {
                $this->jobs[] = new SeedDatabase($this->currentTenant(), $seeder);
            } else {
                $class = is_string($seeder) ? $seeder : get_debug_type($seeder);

                throw new InvalidArgumentException("Seeder [$class] must be a valid seeder class or closure.");
            }
        }
    }

    public function checkSerializableClosureInMaybeTenantAware(): void
    {
        if (! in_array(SerializableClosure::class, (array) Config::get('multitenancy.maybe_tenant_aware_jobs', []))) {
            throw SerializableClosureIsNotMaybeTenantAware::make();
        }
    }

    protected function currentTenant(): Tenant
    {
        $tenant = Tenant::current();

        if (! $tenant) {
            throw NoCurrentTenant::make();
        }

        return $tenant;
    }
}
