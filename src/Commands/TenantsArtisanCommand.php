<?php

namespace Glimmer\Tenancy\Commands;

use Glimmer\Tenancy\Commands\Concerns\IsTenantAware;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class TenantsArtisanCommand extends \Spatie\Multitenancy\Commands\TenantsArtisanCommand
{
    use IsTenantAware {
        execute as protected executeForTenants;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->artisanCommandExitCode = self::SUCCESS;

        $exitCode = $this->executeForTenants($input, $output);

        return $exitCode ?: $this->artisanCommandExitCode;
    }
}
