<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationListItemData extends Data
{
    /**
     * @param  array<string, string>  $remarks
     */
    public function __construct(
        public int $id,
        public string $reference,
        public string $shortCode,
        public string $status,
        public ?string $groupName,
        public ?string $bookerName,
        public ?string $bookerPhone,
        public ?string $bookerEmail,
        public ?string $firstArrival,
        public ?string $lastDeparture,
        public int $unitCount,
        public int $adults,
        public int $children,
        public ?string $bookingSourceName,
        public ?string $companyName,
        public ?string $salesPersonName,
        public ?string $marketSegmentName,
        public string $roomTotal,
        public string $charged,
        public string $paid,
        public string $billed,
        public string $balance,
        public array $remarks,
    ) {}

    public static function fromModel(Reservation $reservation, bool $canViewGuests): self
    {
        $remarks = [];

        foreach ($reservation->remarks as $remark) {
            /** @var ReservationRemark $remark */
            $remarks[$remark->kind->value] = $remark->body;
        }

        return new self(
            id: $reservation->id,
            reference: $reservation->reference,
            shortCode: $reservation->short_code,
            status: $reservation->status->value,
            groupName: $reservation->group_name,
            bookerName: $canViewGuests ? $reservation->booker?->full_name : null,
            bookerPhone: $canViewGuests ? $reservation->booker?->phone : null,
            bookerEmail: $canViewGuests ? $reservation->booker?->email : null,
            firstArrival: $reservation->getAttribute('first_arrival') !== null ? (string) $reservation->getAttribute('first_arrival') : null,
            lastDeparture: $reservation->getAttribute('last_departure') !== null ? (string) $reservation->getAttribute('last_departure') : null,
            unitCount: (int) ($reservation->getAttribute('live_unit_count') ?? 0),
            adults: (int) ($reservation->getAttribute('total_adults') ?? 0),
            children: (int) ($reservation->getAttribute('total_children') ?? 0),
            bookingSourceName: $reservation->bookingSource?->name,
            companyName: $reservation->company?->name,
            salesPersonName: $reservation->salesPerson?->name,
            marketSegmentName: $reservation->marketSegment?->name,
            roomTotal: (string) ($reservation->getAttribute('stay_total') ?? '0.00'),
            charged: (string) ($reservation->getAttribute('charged') ?? '0.00'),
            paid: (string) ($reservation->getAttribute('paid') ?? '0.00'),
            billed: (string) ($reservation->getAttribute('billed') ?? '0.00'),
            balance: (string) ($reservation->getAttribute('balance') ?? '0.00'),
            remarks: $remarks,
        );
    }
}
