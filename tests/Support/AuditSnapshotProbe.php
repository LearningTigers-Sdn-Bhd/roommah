<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\NightAudit\AuditSnapshot;
use App\Models\NightAudit\NightAudit;
use App\Services\NightAudit\AuditOwnership;

// Production does not resolve the runner until the real snapshot writer is installed.
final class AuditSnapshotProbe implements AuditSnapshot
{
    /** @var array<int, string> */
    private array $written = [];

    public static function bind(): void
    {
        app()->instance(AuditSnapshot::class, new self);
    }

    public function __invoke(NightAudit $audit, AuditOwnership $owner): void
    {
        $this->written[$audit->id] = $owner->lockForProperty($audit->property_id)->toDateString();
    }

    public function exists(NightAudit $audit): bool
    {
        return ($this->written[$audit->id] ?? null) === $audit->businessDate->date->toDateString();
    }
}
