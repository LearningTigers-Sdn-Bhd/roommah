<?php

declare(strict_types=1);

namespace App\Data\Group;

use App\Enums\Reservations\ReservationStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GroupBookingData extends Data
{
    public function __construct(
        public int $id,
        public string $reference,
        public ReservationStatus $status,
        public string $propertyCode,
        public string $propertyName,
        public ?string $booker,
        public ?string $arrival,
        public ?string $departure,
        public ?string $currency,
        public ?string $roomTotal,
        public ?string $balance,
        public string $url,
    ) {}
}
