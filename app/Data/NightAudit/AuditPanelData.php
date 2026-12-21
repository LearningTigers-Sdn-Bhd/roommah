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
     * @param  array<int, array{guest: string|null, reference: string}>  $bookings  Keyed by reservation id
     * @param  array<int, string>  $guests  Primary guest name keyed by reservation unit id
     * @param  array{run: bool, force: bool, manage_reservations: bool}  $permissions
     * @param  list<array{exception_id: int, event_id: int, event: string, detail: string}>  $events
     * @param  list<array{id: int, name: string, type: string, requires_reference: bool}>  $payment_methods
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
        public bool $can_run,
        public bool $can_force,
        public bool $can_resume,
        public array $bookings,
        public array $guests,
        public array $events,
        public array $payment_methods,
    ) {}
}
