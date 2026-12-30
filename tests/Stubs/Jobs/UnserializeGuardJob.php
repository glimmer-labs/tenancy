<?php

namespace Glimmer\Tenancy\Tests\Stubs\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Spatie\Multitenancy\Jobs\TenantAware;

class UnserializeGuardJob implements ShouldQueue, TenantAware
{
    use Queueable;

    public function __wakeup(): void
    {
        throw new RuntimeException('Job should not be unserialized.');
    }

    public function handle(): void
    {
        //
    }
}
