<?php

namespace Glimmer\Tenancy\Actions;

use Glimmer\Tenancy\Jobs\Concerns\MaybeTenantAware;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobRetryRequested;
use Illuminate\Support\Arr;
use ReflectionClass;
use ReflectionException;
use Spatie\Multitenancy\Actions\MakeQueueTenantAwareAction;
use Spatie\Multitenancy\Contracts\IsTenant;
use Spatie\Multitenancy\Exceptions\CurrentTenantCouldNotBeDeterminedInTenantAwareJob;
use Throwable;

class MakeQueueMaybeTenantAwareAction extends MakeQueueTenantAwareAction
{
    /**
     * @throws ReflectionException
     * @throws CurrentTenantCouldNotBeDeterminedInTenantAwareJob
     */
    protected function bindOrForgetCurrentTenant(JobProcessing|JobRetryRequested $event): void
    {
        $job = $this->resolveJobFromEvent($event);
        $isMaybeTenantAware = $this->jobIsMaybeTenantAware($job);

        if ($this->jobIsTenantAware($job) || $isMaybeTenantAware) {
            try {
                $tenant = $this->findTenant($event);

                $tenant->makeCurrent();

                $this->bindAsCurrentTenant($tenant);

                return;
            } catch (CurrentTenantCouldNotBeDeterminedInTenantAwareJob $e) {
                if (! $isMaybeTenantAware) {
                    if ($event instanceof JobProcessing) {
                        $event->job->delete();
                    }

                    throw $e;
                }
            }
        }

        app(IsTenant::class)::forgetCurrent();
    }

    protected function jobIsTenantAware(object|string|null $job): bool
    {
        return $this->resolveTenantAwarenessForJob($job);
    }

    protected function jobIsMaybeTenantAware(object|string|null $job): bool
    {
        if ($job === null) {
            return false;
        }

        $reflection = new ReflectionClass($job);
        $concern = config('multitenancy.maybe_tenant_aware_interface', MaybeTenantAware::class);
        $config = (array) config('multitenancy.maybe_tenant_aware_jobs', []);

        return $reflection->implementsInterface($concern) || in_array($reflection->name, $config);
    }

    /**
     * Resolve the job from the event payload without deleting it when no tenant is found.
     *
     * @throws ReflectionException
     */
    protected function resolveJobFromEvent(JobProcessing|JobRetryRequested $event): object|string|null
    {
        $payload = $this->getEventPayload($event);

        if (! is_array($payload)) {
            return null;
        }

        if (! isset($payload['data']['command'])) {
            return $this->jobClassFromLegacyPayload($payload);
        }

        if (static::class === self::class) {
            $jobClass = $payload['data']['commandName'] ?? null;
            $queueableToJob = (array) config('multitenancy.queueable_to_job', []);

            if (is_string($jobClass) && class_exists($jobClass)) {
                if (! Arr::get($queueableToJob, $jobClass)) {
                    return $jobClass;
                }
            }
        }

        $serializedCommand = $payload['data']['command'];

        if (! str_starts_with($serializedCommand, 'O:')) {
            $serializedCommand = app(Encrypter::class)->decrypt($serializedCommand);
        }

        try {
            $command = unserialize($serializedCommand);
        } catch (Throwable) {
            if ($tenantId = $this->resolveTenantId($event)) {
                $tenant = app(IsTenant::class)::find($tenantId);
                $tenant?->makeCurrent();
            }

            $command = unserialize($serializedCommand);
        }

        return $this->getJobFromQueueable($command);
    }

    /**
     * @throws ReflectionException
     */
    protected function getJobReflection(JobProcessing|JobRetryRequested $event): ReflectionClass
    {
        $job = $this->resolveJobFromEvent($event);

        if ($job === null) {
            throw new ReflectionException('Could not resolve the job class from the event payload.');
        }

        return new ReflectionClass($job);
    }

    /**
     * Find the tenant without deleting the job, as MaybeTenantAware jobs are allowed to run without a tenant.
     *
     * @throws CurrentTenantCouldNotBeDeterminedInTenantAwareJob
     */
    protected function findTenant(JobProcessing|JobRetryRequested $event): IsTenant
    {
        $tenantId = $this->resolveTenantId($event);

        if (! $tenantId) {
            throw CurrentTenantCouldNotBeDeterminedInTenantAwareJob::noIdSet($event);
        }

        if (! $tenant = app(IsTenant::class)::find($tenantId)) {
            throw CurrentTenantCouldNotBeDeterminedInTenantAwareJob::noTenantFound($event);
        }

        return $tenant;
    }
}
