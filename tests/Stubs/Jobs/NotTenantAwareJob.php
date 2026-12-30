<?php

namespace Glimmer\Tenancy\Tests\Stubs\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Multitenancy\Jobs\NotTenantAware;

class NotTenantAwareJob implements NotTenantAware, ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        //
    }
}
