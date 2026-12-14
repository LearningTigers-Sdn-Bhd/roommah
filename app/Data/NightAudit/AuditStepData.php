<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

use App\Enums\NightAudit\AuditStep;
use App\Enums\NightAudit\AuditStepStatus;
use App\Models\NightAudit\NightAuditStep;
use Spatie\LaravelData\Data;

final class AuditStepData extends Data
{
    public function __construct(
        public AuditStep $step,
        public ?AuditStepStatus $status,
        public int $processed_count,
        public int $failed_count,
        public ?string $started_at,
        public ?string $finished_at,
        public ?string $code,
        public ?string $message,
    ) {}

    public static function fromStep(AuditStep $step, ?NightAuditStep $row): self
    {
        $message = match ($row?->error_message) {
            null => null,
            'worker_interrupted' => (string) __('The audit worker stopped. Resume this attempt to continue.'),
            default => (string) __('This step did not finish. Review the audit, then resume to continue from this step.'),
        };

        return new self($step, $row?->status, $row->processed_count ?? 0, $row->failed_count ?? 0,
            $row?->started_at?->toIso8601String(), $row?->finished_at?->toIso8601String(), $row?->error_message, $message);
    }
}
