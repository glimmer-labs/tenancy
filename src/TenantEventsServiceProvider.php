<?php

namespace Glimmer\Tenancy;

use Closure;
use Glimmer\Tenancy\Jobs\Concerns\EventExceptionHandler;
use Glimmer\Tenancy\Jobs\Concerns\TenantEventQueue;
use Illuminate\Foundation\Bus\PendingChain;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class TenantEventsServiceProvider extends ServiceProvider
{
    protected const REGISTERED_EVENTS_KEY = 'glimmer.tenancy.registered_tenant_events';

    public function boot(): void
    {
        $config = Config::get('multitenancy.tenant_events', []);

        if (! is_array($config)) {
            throw new InvalidArgumentException('The multitenancy.tenant_events config must be an array.');
        }

        $registered = $this->app->bound(self::REGISTERED_EVENTS_KEY)
            ? $this->app->make(self::REGISTERED_EVENTS_KEY)
            : [];

        foreach ($config as $event => $definition) {
            if (! is_array($definition)) {
                throw new InvalidArgumentException("Tenant events for [$event] must be configured as an array.");
            }

            $modelClass = Config::get('multitenancy.tenant_model');
            $signature = $this->signature($event, $definition, $modelClass);

            if (($registered[$event]['signature'] ?? null) === $signature) {
                continue;
            }

            $listener = $this->buildListener($event, $definition);

            if (isset($registered[$event])) {
                $this->unregisterListener($registered[$event]);
            }

            if ($listener === null) {
                unset($registered[$event]);

                continue;
            }

            if (! is_string($modelClass) || ! class_exists($modelClass)) {
                throw new InvalidArgumentException("Tenant model [$modelClass] not found.");
            }

            $modelClass::registerModelEvent($event, $listener);

            $registered[$event] = [
                'signature' => $signature,
                'event' => $event,
                'model' => $modelClass,
                'listener' => $listener,
            ];
        }

        foreach (array_keys($registered) as $event) {
            if (! array_key_exists($event, $config)) {
                $this->unregisterListener($registered[$event]);
                unset($registered[$event]);
            }
        }

        $this->app->instance(self::REGISTERED_EVENTS_KEY, $registered);
    }

    protected function signature(string $event, array $definition, mixed $modelClass): string
    {
        return $event.':'.md5(serialize([$definition, $modelClass]));
    }

    protected function buildListener(string $event, array $definition): ?Closure
    {
        $jobs = collect($definition)
            ->except('catch')
            ->map(function ($job) {
                if (! is_string($job) || ! class_exists($job) || ! is_subclass_of($job, TenantEventQueue::class)) {
                    $class = is_string($job) ? $job : get_debug_type($job);

                    throw new InvalidArgumentException("Tenant event job [$class] must extend ".TenantEventQueue::class.'.');
                }

                return $job;
            });

        if ($jobs->isEmpty()) {
            return null;
        }

        $catch = $definition['catch'] ?? null;

        if ($catch !== null) {
            if (! class_exists($catch) || ! is_subclass_of($catch, EventExceptionHandler::class)) {
                throw new InvalidArgumentException('The catch key must be a class that implements EventExceptionHandler');
            }
        }

        return fn ($model) => Bus::chain($jobs->map(fn ($job) => new $job($model)))
            ->when($catch, fn (PendingChain $chain) => $chain->catch(new $catch))
            ->dispatch();
    }

    protected function unregisterListener(array $registered): void
    {
        $listener = $registered['listener'] ?? null;
        $modelClass = $registered['model'] ?? null;
        $event = $registered['event'] ?? null;

        if (! $listener instanceof Closure || ! is_string($modelClass) || ! is_string($event) || ! class_exists($modelClass)) {
            return;
        }

        $eventName = 'eloquent.'.$event.': '.$modelClass;
        $dispatcher = $modelClass::getEventDispatcher();

        if (! $dispatcher) {
            return;
        }

        $remainingListeners = array_values(array_filter(
            $dispatcher->getRawListeners()[$eventName] ?? [],
            fn ($registeredListener) => $registeredListener !== $listener
        ));

        $dispatcher->forget($eventName);

        foreach ($remainingListeners as $remainingListener) {
            $dispatcher->listen($eventName, $remainingListener);
        }
    }
}
