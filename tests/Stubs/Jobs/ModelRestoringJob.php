<?php

namespace Glimmer\Tenancy\Tests\Stubs\Jobs;

use Glimmer\Tenancy\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Spatie\Multitenancy\Jobs\TenantAware;

class ModelRestoringJob implements ShouldQueue, TenantAware
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public static bool $handled = false;

    public function __construct(public Tenant $model) {}

    public function handle(): void
    {
        self::$handled = true;
    }
}
