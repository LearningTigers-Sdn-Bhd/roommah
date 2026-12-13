<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Models\Reservations\Reservation;

final readonly class CancelUnitsResult
{
    public const string REFUSAL_NO_UNITS = 'no_units_selected';

    private function __construct(
        public ?Reservation $reservation,
        public ?string $refusal,
        public int $count = 0,
        public string $totalFee = '0.00',
        public ?int $failedUnitId = null,
    ) {}

    public static function done(Reservation $reservation, int $count, string $totalFee): self
    {
        return new self($reservation, null, $count, $totalFee);
    }

    public static function refused(string $refusal, ?int $failedUnitId = null): self
    {
        return new self(null, $refusal, 0, '0.00', $failedUnitId);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
