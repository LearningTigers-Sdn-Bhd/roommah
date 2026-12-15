<?php

declare(strict_types=1);

namespace App\Data\NightAudit;

final readonly class ReadinessEntry
{
    /** @param list<string> $allowed_actions */
    public function __construct(
        public string $label,
        public string $detail,
        public array $allowed_actions,
        public ?int $reservation_unit_id = null,
        public ?int $folio_id = null,
        public ?int $exception_id = null,
        public ?string $audit_date = null,
        public ?string $exception_code = null,
        public ?string $amount = null,
        public ?string $no_show_fee = null,
        public ?int $facility_booking_id = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
