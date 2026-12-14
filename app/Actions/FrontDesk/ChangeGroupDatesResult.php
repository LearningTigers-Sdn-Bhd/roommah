<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Support\Refusable;

final readonly class ChangeGroupDatesResult implements Refusable
{
    public const string REFUSAL_NO_UNITS = 'no_units_selected';

    public const string REFUSAL_SHORTER_IN_HOUSE = 'shorter_in_house';

    private function __construct(
        public ?string $refusal,
        public int $changed = 0,
        public int $unassignedUnits = 0,
        public ?int $failedUnitId = null,
    ) {}

    public static function done(int $changed, int $unassignedUnits): self
    {
        return new self(null, $changed, $unassignedUnits);
    }

    public static function refused(string $refusal, ?int $failedUnitId = null): self
    {
        return new self($refusal, 0, 0, $failedUnitId);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
