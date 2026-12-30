<?php

namespace Glimmer\Tenancy\Support;

use InvalidArgumentException;
use Spatie\Multitenancy\Contracts\IsTenant;

class TenantKey
{
    public static function for(IsTenant $tenant): int|string
    {
        if (! method_exists($tenant, 'getKey')) {
            throw new InvalidArgumentException('The tenant model must provide a getKey() method.');
        }

        $key = $tenant->getKey();

        if (! is_int($key) && ! is_string($key)) {
            throw new InvalidArgumentException('The tenant key must be an integer or string.');
        }

        return $key;
    }
}
