<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservations\UnitGuest;

final readonly class AttachGuestResult
{
    public const string REFUSAL_GUEST_NOT_FOUND = 'guest_not_found';

    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_ALREADY_ATTACHED = 'already_attached';

    public const string REFUSAL_BED_UNIT_FULL = 'bed_unit_full';

    public const string REFUSAL_UNIT_FULL = 'unit_full';

    private function __construct(
        public ?UnitGuest $unitGuest,
        public ?string $refusal,
    ) {}

    public static function attached(UnitGuest $unitGuest): self
    {
        return new self($unitGuest, null);
    }

    public static function refused(string $code): self
    {
        return new self(null, $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
