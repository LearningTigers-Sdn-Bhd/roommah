<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Exceptions\ActionRefused;
use App\Jobs\NightAudit\RunNightAuditJob;
use App\Models\NightAudit\NightAudit;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\NightAudit\AuditGate;
use App\Services\NightAudit\AuditLock;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

final class StartManualAudit
{
    public function __construct(
        private AuditGate $gate,
        private CurrentBusinessDate $current,
        private AuditLock $lock,
        private Cache $cache,
        private Dispatcher $bus,
    ) {}

    public function __invoke(Property $property, User $actor, int $dateId, bool $force, ?string $reason, ?int $resumeAttempt): void
    {
        $this->gate->authorize($property, AuditTrigger::Manual, $actor, $force, $reason);
        $date = $this->current->get($property);

        if ($date === null) {
            throw ActionRefused::because(__('Open a business date before running night audit.'), 'no_business_date');
        }

        if ($date->id !== $dateId) {
            $property->businessDates()->findOrFail($dateId);
            throw ActionRefused::because(__('The business date has changed. Refresh the audit panel.'), 'stale_business_date', 409);
        }

        if ($date->status === BusinessDateStatus::Open && $resumeAttempt === null) {
            $this->gate->checkNew($property, $date, AuditTrigger::Manual, $force);
        } else {
            $this->checkResume($property->id, $dateId, $resumeAttempt);
        }

        $this->queue(new RunNightAuditJob($property->id, $dateId, AuditTrigger::Manual, $actor->id, $force, $force ? trim((string) $reason) : null, $resumeAttempt));
    }

    /** A queued run for this property would make Laravel skip the job silently, so refuse instead. */
    private function queue(RunNightAuditJob $job): void
    {
        $lock = new UniqueLock($this->cache);

        if (! $lock->acquire($job)) {
            throw ActionRefused::because(__('A night audit is already queued for this property. Refresh the audit panel.'), 'already_running', 409);
        }

        try {
            $this->bus->dispatch($job->afterCommit());
        } catch (Throwable $error) {
            $lock->release($job);

            throw $error;
        }
    }

    private function checkResume(int $propertyId, int $dateId, ?int $attempt): void
    {
        $audit = NightAudit::query()->where('property_id', $propertyId)->where('business_date_id', $dateId)->first();

        if ($audit?->status === AuditStatus::Running && ($attempt === null || $this->lock->held($propertyId))) {
            throw ActionRefused::because(__('An audit already owns this business date.'), 'already_running', 409);
        }

        if ($audit === null || $attempt !== $audit->attempt || $audit->status === AuditStatus::Completed) {
            throw ActionRefused::because(__('Refresh the audit panel and resume its current attempt.'), 'stale_audit', 409);
        }
    }
}
