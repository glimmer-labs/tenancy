<?php

namespace Glimmer\Tenancy\Tasks;

use Glimmer\Tenancy\Support\TenantKey;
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
        $tenantKey = (string) TenantKey::for($tenant);

        ConfigFacade::set('scout.database', $tenantKey);
        ConfigFacade::set('scout.prefix', $tenantKey.'.'.($this->originalPrefix ?? ''));
    }

    public function forgetCurrent(): void
    {
        ConfigFacade::set('scout.database', $this->originalDatabase);
        ConfigFacade::set('scout.prefix', $this->originalPrefix);
    }
}
