<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservations\Reservation;
use Carbon\CarbonInterface;

final readonly class BookingResult
{
    public const string REFUSAL_BOOKER_REQUIRED = 'booker_required';

    public const string REFUSAL_GUEST_NAME_REQUIRED = 'guest_name_required';

    public const string REFUSAL_UNIT_NOT_FOUND = 'unit_not_found';

    private function __construct(
        public ?Reservation $reservation,
        public ?string $refusal,
        public ?int $lineIndex = null,
        public ?int $unitIndex = null,
        public ?int $guestIndex = null,
        public ?CarbonInterface $date = null,
    ) {}

    public static function created(Reservation $reservation): self
    {
        return new self($reservation, null);
    }

    public static function refused(
        string $code,
        ?int $lineIndex = null,
        ?int $unitIndex = null,
        ?int $guestIndex = null,
        ?CarbonInterface $date = null,
    ): self {
        return new self(null, $code, $lineIndex, $unitIndex, $guestIndex, $date);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
