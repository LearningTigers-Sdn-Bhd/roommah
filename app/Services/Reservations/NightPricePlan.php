<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use Brick\Money\Money;

final readonly class NightPricePlan
{
    /**
     * @param  list<PlannedNightPrice>  $nights
     */
    private function __construct(
        public array $nights,
        public ?string $businessDate,
        public ?Money $difference,
        public ?string $refusal,
    ) {}

    /**
     * @param  list<PlannedNightPrice>  $nights
     */
    public static function planned(array $nights, ?string $businessDate, Money $difference): self
    {
        return new self($nights, $businessDate, $difference, null);
    }

    public static function refused(string $code): self
    {
        return new self([], null, null, $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
