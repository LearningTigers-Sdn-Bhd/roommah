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
     * @param  array{
     *     roomTypes: list<array{id: int, name: string, sell_unit: string, max_adults: int, max_children: int}>,
     *     ratePlans: list<array{id: int, name: string, pricing_basis: string, room_type_ids: list<int>, min_rooms: int|null, max_rooms: int|null, company_access: string, company_at_desk: bool, company_market: string, desk_company_ids: list<int|string>}>,
     *     chargeItems: list<array{id: int, name: string, charging_unit: string, default_amount: string|null, allow_override: bool}>,
     *     discounts: list<array{id: int, name: string, type: string, value: string|null}>,
     *     companies: list<array{id: int, name: string, market: string|null}>
     * }|null  $editOptions
     * @param  list<array{locale: string, body: string, custom: bool, show_recipient: bool, show_prices: bool, show_cancellation_policy: bool, show_payment_details: bool}>  $confirmationLetters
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
        public ?array $editOptions,
        public array $confirmationLetters,
        public ?array $paymentSchedule = null,
    ) {}
}
