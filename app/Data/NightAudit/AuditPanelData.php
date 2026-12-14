<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

use App\Enums\BusinessDates\BusinessDateStatus;
use Spatie\LaravelData\Data;

final class AuditPanelData extends Data
{
    /**
     * @param  array{id: int, date: string, status: BusinessDateStatus}|null  $business_date
     * @param  list<ReadinessGroup>  $groups
     * @param  array{run: bool, force: bool, manage_reservations: bool}  $permissions
     */
    public function __construct(
        public ?array $business_date,
        public string $local_date,
        public string $local_time,
        public string $status,
        public int $blocker_count,
        public int $warning_count,
        public array $groups,
        public ?AuditRunData $audit,
        public ?AuditRunData $previous_result,
        public ?string $next_scheduled_close,
        public array $permissions,
        public bool $execution_available,
        public bool $can_run,
        public bool $can_force,
        public bool $can_resume,
    ) {}
}
