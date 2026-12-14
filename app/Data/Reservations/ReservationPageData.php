<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationPageData extends Data
{
    /**
     * @param  array{id: int, name: string, type: string}|null  $bookingSource
     * @param  array{id: int, name: string}|null  $company
     * @param  array{id: int, name: string}|null  $salesPerson
     * @param  array{id: int, name: string}|null  $marketSegment
     * @param  array{id: int, name: string, email: string|null, phone: string|null, nationality_code: string|null}|null  $booker
     * @param  array<string, string>  $remarks
     * @param  array{first_arrival: string|null, last_departure: string|null, unit_count: int, room_nights: int, stay_type: string}  $staySummary
     * @param  array{room_total: string, charged: string, scheduled_total: string, projected_total: string, paid: string, billed: string, balance: string, projected_balance: string, projection_incomplete: bool, projection_problems: list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>}  $money
     * @param  list<ReservationUnitDetailData>  $units
     * @param  list<ReservationGuestRowData>  $guests
     * @param  list<ReservationActivityData>  $activities
     * @param  array{can_manage: bool, can_change_price: bool, can_view_guests: bool, can_override_restrictions: bool}  $permissions
     * @param  array{deposit_percent: int, paid: string, left: string, stages: list<array{label: string, amount: string, due_at: string, status: string}>}|null  $paymentSchedule
     */
    public function __construct(
        public int $id,
        public string $reference,
        public string $shortCode,
        public string $status,
        public string $billingMode,
        public ?string $collectedTaxesPayer,
        public ?string $groupName,
        public ?string $externalReference,
        public ?string $notes,
        public string $currency,
        public ?array $bookingSource,
        public ?array $company,
        public ?array $salesPerson,
        public ?array $marketSegment,
        public ?string $creatorName,
        public ?array $booker,
        public array $remarks,
        public array $staySummary,
        public array $money,
        public array $units,
        public array $guests,
        public array $activities,
        public array $permissions,
        public ?array $paymentSchedule = null,
    ) {}
}
