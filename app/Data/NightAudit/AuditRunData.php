<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

use App\Enums\NightAudit\AuditStatus;
use App\Enums\NightAudit\AuditTrigger;
use Spatie\LaravelData\Data;

final class AuditRunData extends Data
{
    /**
     * @param  list<AuditStepData>  $steps
     * @param  list<AuditExceptionData>  $exceptions
     */
    public function __construct(
        public int $id,
        public int $business_date_id,
        public string $business_date,
        public AuditTrigger $trigger,
        public AuditStatus $status,
        public int $attempt,
        public ?int $run_by,
        public ?string $actor_name,
        public bool $forced,
        public ?string $force_reason,
        public string $started_at,
        public ?string $completed_at,
        public array $steps,
        public array $exceptions,
    ) {}
}
