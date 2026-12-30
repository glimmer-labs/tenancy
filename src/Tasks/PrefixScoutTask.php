<?php

namespace Glimmer\Tenancy\Tasks;

use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Config as ConfigFacade;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;

class PrefixScoutTask implements SwitchTenantTask
{
    public function __construct(
        #[Config('scout.prefix')]
        protected ?string $originalPrefix = '',
        #[Config('scout.database')]
        protected ?string $originalDatabase = null,
    ) {}

    public function makeCurrent(IsTenant $tenant): void
    {
        ConfigFacade::set('scout.database', $tenant->getKey());
        ConfigFacade::set('scout.prefix', $tenant->getKey().'.'.($this->originalPrefix ?? ''));
    }

    public function forgetCurrent(): void
    {
        ConfigFacade::set('scout.database', $this->originalDatabase);
        ConfigFacade::set('scout.prefix', $this->originalPrefix);
    }
}
