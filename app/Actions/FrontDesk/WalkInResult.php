<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\BookingResult;
use App\Models\Reservations\Reservation;

final readonly class WalkInResult
{
    /**
     * @param  list<WalkInUnitResult>  $units
     */
    private function __construct(
        public ?Reservation $reservation,
        public ?BookingResult $booking,
        public bool $amountChanged,
        public array $units,
        public string $collected,
        public ?WalkInUnitResult $unitRefusal = null,
    ) {}

    /**
     * @param  list<WalkInUnitResult>  $units
     */
    public static function done(Reservation $reservation, array $units, string $collected): self
    {
        return new self($reservation, null, false, $units, $collected);
    }

    public static function bookingRefused(BookingResult $booking): self
    {
        return new self(null, $booking, false, [], '0.00');
    }

    public static function amountChanged(): self
    {
        return new self(null, null, true, [], '0.00');
    }

    public static function unitRefused(WalkInUnitResult $unit): self
    {
        return new self(null, null, false, [], '0.00', $unit);
    }

    public function isRefused(): bool
    {
        return $this->reservation === null;
    }
}
