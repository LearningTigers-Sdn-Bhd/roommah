<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

use Carbon\CarbonImmutable;

/**
 * What a client asks a hold for. The server decides availability and price; `total` is only the amount the guest saw.
 */
final readonly class NewBookingHoldData
{
    /**
     * @param  list<NewBookingHoldLineData>  $lines
     */
    public function __construct(
        public CarbonImmutable $arrival,
        public CarbonImmutable $departure,
        public string $total,
        public string $guestName,
        public string $guestEmail,
        public string $guestPhone,
        public string $guestNationality,
        public array $lines,
        public ?string $specialRequests = null,
        public ?string $guestIp = null,
    ) {}
}
