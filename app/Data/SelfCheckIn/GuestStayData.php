<?php

declare(strict_types=1);

namespace App\Data\SelfCheckIn;

use App\Models\Reservations\ReservationUnit;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GuestStayData extends Data
{
    public function __construct(
        public string $arrivalDate,
        public string $departureDate,
    ) {}

    public static function fromUnit(ReservationUnit $stay): self
    {
        return new self($stay->arrival_date->toDateString(), $stay->departure_date->toDateString());
    }
}
