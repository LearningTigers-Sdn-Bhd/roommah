<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use stdClass;

#[TypeScript]
final class CommissionBookingRowData extends Data
{
    public function __construct(
        public readonly int $reservationId,
        public readonly int $propertyId,
        public readonly string $propertyName,
        public readonly string $bookingReference,
        public readonly string $sourceName,
        public readonly string $bookedAt,
        public readonly ?string $checkIn,
        public readonly ?string $checkOut,
        public readonly string $guestName,
        public readonly CommissionBookingAmountsData $amounts,
    ) {}

    public static function fromRow(stdClass $row): self
    {
        return new self(
            $row->reservation_id,
            $row->property_id,
            $row->property_name,
            $row->reference,
            $row->source_name,
            $row->created_at,
            $row->check_in,
            $row->check_out,
            $row->guest_name,
            CommissionBookingAmountsData::fromRow($row),
        );
    }
}
