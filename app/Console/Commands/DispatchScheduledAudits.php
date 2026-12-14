<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditTrigger;
use App\Enums\Property\PropertyStatus;
use App\Jobs\NightAudit\RunNightAuditJob;
use App\Models\BusinessDates\BusinessDate;
use App\Services\NightAudit\DueAudits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DispatchScheduledAudits extends Command
{
    protected $signature = 'night-audit:dispatch-scheduled';

    protected $description = 'Queue open business dates due for automatic closing';

    public function handle(DueAudits $due): int
    {
        $dates = BusinessDate::query()->where('status', BusinessDateStatus::Open)
            ->whereHas('property', fn ($q) => $q->where('status', PropertyStatus::Live))
            ->whereHas('property.settings', fn ($q) => $q->where('auto_audit_enabled', true))
            ->with('property.settings')->lazyById(100);
        $result = self::SUCCESS;
        foreach ($dates as $date) {
            try {
                $at = $due->dueAt($date->property, $date->date);
                if ($at !== null && now()->gte($at)) {
                    RunNightAuditJob::dispatch($date->property_id, $date->id, AuditTrigger::Scheduled);
                }
            } catch (Throwable $error) {
                $result = self::FAILURE;
                Log::error('Scheduled night audit dispatch failed', ['property_id' => $date->property_id, 'business_date_id' => $date->id, 'exception_class' => $error::class]);
            }
        }

        return $result;
    }
}
