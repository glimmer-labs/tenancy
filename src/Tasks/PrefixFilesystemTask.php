<?php

namespace Glimmer\Tenancy\Tasks;

use Glimmer\Tenancy\Support\TenantKey;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Tasks\SwitchTenantTask;

class PrefixFilesystemTask implements SwitchTenantTask
{
    protected string $originalStorage;

    protected array $originalPrefixes = [];

    protected ?string $activePrefix = null;

    public function __construct()
    {
        $this->originalStorage = storage_path();

        foreach ((array) Config::get('filesystems.disks', []) as $disk => $config) {
            $this->originalPrefixes[$disk] = $config['prefix'] ?? '';
        }
    }

    public function makeCurrent(IsTenant $tenant): void
    {
        $this->setStoragePrefix((string) TenantKey::for($tenant));
    }

    public function forgetCurrent(): void
    {
        $this->setStoragePrefix(null);
    }

    private function setStoragePrefix(?string $prefix): void
    {
        foreach ((array) Config::get('filesystems.disks', []) as $disk => $config) {
            $config['prefix'] = $this->originalPrefixFor($disk, $config).($prefix ? "/$prefix" : '');
            Config::set(["filesystems.disks.$disk" => $config]);
            Storage::forgetDisk($disk);
        }

        App::useStoragePath($prefix ? $this->originalStorage."/$prefix" : $this->originalStorage);

        $this->activePrefix = $prefix;
    }

    private function originalPrefixFor(string $disk, array $config): string
    {
        if (isset($this->originalPrefixes[$disk])) {
            return $this->originalPrefixes[$disk];
        }

        $prefix = (string) ($config['prefix'] ?? '');

        if ($this->activePrefix !== null && str_ends_with($prefix, "/{$this->activePrefix}")) {
            $prefix = substr($prefix, 0, -strlen("/{$this->activePrefix}"));
        }

        return $this->originalPrefixes[$disk] = $prefix;
    }
}
