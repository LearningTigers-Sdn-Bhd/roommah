<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditStep;
use App\Models\NightAudit\NightAudit;
use App\Services\NightAudit\AuditOwnership;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CloseAndOpenNext
{
    public function __construct(private AuditProgress $progress, private AuditSnapshot $snapshot) {}

    public function __invoke(NightAudit $audit, AuditOwnership $owner): NightAudit
    {
        return DB::transaction(function () use ($audit, $owner): NightAudit {
            $date = $owner->lockForAudit($audit);

            if ($this->progress->pending($audit) !== [AuditStep::CloseAndOpenNext] || ! $this->snapshot->exists($audit)) {
                throw new LogicException('The audit has incomplete preceding work or no committed statistics.');
            }

            $step = $this->progress->start($audit, AuditStep::CloseAndOpenNext);
            $date->update([
                'status' => BusinessDateStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $audit->run_by,
            ]);
            $audit->property->businessDates()->create([
                'date' => $date->date->addDay()->toDateString(),
                'status' => BusinessDateStatus::Open,
                'opened_at' => now(),
            ]);
            $this->progress->finish($step, 1);
            $audit->update(['status' => AuditStatus::Completed, 'completed_at' => now()]);
            $this->progress->log($audit, 'night-audit.completed', 'Night audit completed');
            $this->progress->notifyAfterCommit($audit);

            return $audit;
        });
    }
}
