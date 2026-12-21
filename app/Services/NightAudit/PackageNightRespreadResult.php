<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Models\Reservations\UnitNight;
use Brick\Money\Money;

/** The nights to reprice with their new amounts, or a refusal code. */
final readonly class PackageNightRespreadResult
{
    /**
     * @param  list<UnitNight>  $nights  Nights that get a new price, in date order
     * @param  list<Money>  $amounts  Their new amounts, in the same order
     * @param  list<UnitNight>  $chargedNights  Charged nights left as they are
     * @param  list<int>  $chargedNightIds  In a whole-stay spread, the nights in `$nights` already charged
     */
    public function __construct(
        public array $nights = [],
        public array $amounts = [],
        public array $chargedNights = [],
        public ?Money $total = null,
        public ?string $refusal = null,
        public bool $wholeStay = false,
        public array $chargedNightIds = [],
    ) {}

    /** Correcting a charged night, or moving a price set by hand, is a price change like any other. */
    public function needsChangePrice(): bool
    {
        foreach ($this->nights as $index => $night) {
            if ($night->override_amount !== null && ! $this->amounts[$index]->isEqualTo($night->override_amount)) {
                return true;
            }
        }

        return $this->wholeStay;
    }

    public function isCharged(UnitNight $night): bool
    {
        return in_array($night->id, $this->chargedNightIds, true);
    }
}
