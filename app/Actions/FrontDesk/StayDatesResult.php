<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Models\Reservations\ReservationUnit;

final readonly class StayDatesResult
{
    private function __construct(
        public ?ReservationUnit $unit,
        public ?string $refusal,
        public string $fee = '0.00',
        public bool $feePosted = false,
        public int $unassignedNights = 0,
    ) {}

    public static function done(
        ReservationUnit $unit,
        string $fee = '0.00',
        bool $feePosted = false,
        int $unassignedNights = 0,
    ): self {
        return new self($unit, null, $fee, $feePosted, $unassignedNights);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
