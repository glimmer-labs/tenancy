<?php

namespace Glimmer\Tenancy\Jobs\TenantEvents;

use Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class MigrateDatabase extends TenantEventQueue
{
    public function handle(): void
    {
        $this->tenant->execute(function () {
            $exitCode = Artisan::call($this->shouldUseMigrateFresh() ? 'migrate:fresh' : 'migrate', [
                '--force' => true,
                '--path' => 'database/migrations/tenant',
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException("Migrating tenant database failed with exit code [$exitCode].");
            }
        });
    }

    public function shouldUseMigrateFresh(): bool
    {
        if (! Context::get('migrate:fresh', false)) {
            return false;
        }

        return $this->tenant->execute(function () {
            $connection = DB::connection();

            try {
                $connection->getPdo();

                return $connection->getSchemaBuilder()->hasTable('migrations');
            } catch (Throwable) {
                return false;
            } finally {
                $connection->disconnect();
            }
        });
    }

    /**
     * @deprecated Use shouldUseMigrateFresh() instead.
     */
    public function databaseExists(): bool
    {
        return $this->shouldUseMigrateFresh();
    }
}
