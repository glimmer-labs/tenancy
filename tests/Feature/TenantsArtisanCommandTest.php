<?php

use Glimmer\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Exceptions;

it('propagates failed tenant artisan commands', function () {
    $tenant = Tenant::factory()->create();

    app(Kernel::class)->registerCommand(new class extends Command
    {
        protected $signature = 'fail-test {--tenant=*}';

        public function handle(): int
        {
            return self::FAILURE;
        }
    });

    $this->artisan('tenants:artisan "fail-test" --tenant='.$tenant->getKey())
        ->assertExitCode(Command::FAILURE);
});

it('continues running remaining tenants with continue-on-error', function () {
    Tenant::factory()->count(2)->create();

    $command = new class extends Command
    {
        public static array $ranForTenantIds = [];

        protected $signature = 'throw-test {--tenant=*}';

        public function handle(): int
        {
            self::$ranForTenantIds[] = Tenant::current()->getKey();

            throw new RuntimeException('boom');
        }
    };

    app(Kernel::class)->registerCommand($command);
    Exceptions::fake();

    $this->artisan('tenants:artisan "throw-test" --continue-on-error')
        ->assertExitCode(Command::FAILURE);

    expect($command::$ranForTenantIds)->toHaveCount(2);

    Exceptions::assertReported(RuntimeException::class);
});
