<?php

namespace Glimmer\Tenancy\Tasks;

use Glimmer\Tenancy\Support\SqliteDatabasePath;
use Glimmer\Tenancy\Support\TenantKey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;

class SwitchDatabaseConnectionTask implements SwitchTenantTask
{
    protected Collection $addedConnections;

    public function __construct(
        #[\Illuminate\Container\Attributes\Config('database.default')]
        protected string $defaultConnection,
        #[\Illuminate\Container\Attributes\Config('database.connections')]
        protected array $connectionsConfig,
        #[\Illuminate\Container\Attributes\Config('multitenancy.tenant_database_connection_name')]
        protected ?string $tenantConnection,
        #[\Illuminate\Container\Attributes\Config('queue.connections')]
        protected array|Collection $queueConnections,
    ) {
        $this->addedConnections = new Collection([]);
        $this->queueConnections = new Collection($this->queueConnections);

        Config::set('multitenancy.landlord_database_connection_name', $this->defaultConnection);

        if (isset($_SERVER['LARAVEL_OCTANE'])) {
            app(IsTenant::class)->each(fn (IsTenant $tenant) => $this->createConnection($tenant));
        }
    }

    /**
     * @throws RuntimeException
     */
    protected function createConnection(IsTenant $tenant): void
    {
        $databaseName = $tenant->getDatabaseName();
        $databaseConnection = $tenant->database_connection ?? $this->tenantConnection ?? $this->defaultConnection;

        if (! isset($this->connectionsConfig[$databaseConnection])) {
            throw new RuntimeException("Database connection [$databaseConnection] not found.");
        }

        if ($this->connectionsConfig[$databaseConnection]['driver'] === 'sqlite') {
            $databaseName = SqliteDatabasePath::resolve($databaseName);
        }

        $tenantKey = TenantKey::for($tenant);

        Config::set("database.connections.{$tenantKey}", array_merge(
            $this->connectionsConfig[$databaseConnection],
            $tenant->connection_config?->toArray() ?? [],
            ['database' => $databaseName]
        ));

        $this->addedConnections->put($tenantKey, true);
    }

    public function makeCurrent(IsTenant $tenant): void
    {
        $tenantKey = TenantKey::for($tenant);

        if (! $this->addedConnections->get($tenantKey)) {
            $this->createConnection($tenant);
        }

        Config::set('multitenancy.tenant_database_connection_name', $tenantKey);
        $this->setQueueConnection($this->defaultConnection);
        DB::setDefaultConnection($tenantKey);
    }

    public function setQueueConnection($connection): void
    {
        $this->queueConnections
            ->filter(fn ($c) => $c['driver'] == 'database')
            ->filter(fn ($c) => $c['connection'] == null)
            ->each(fn ($c, $name) => Config::set("queue.connections.$name.connection", $connection));
    }

    public function forgetCurrent(): void
    {
        Config::set('multitenancy.tenant_database_connection_name', null);
        $this->setQueueConnection(null);
        DB::setDefaultConnection($this->defaultConnection);
    }
}
