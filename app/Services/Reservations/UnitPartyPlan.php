<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Reservations\UnitNight;
use App\Services\Rates\Pricing\NightPrice;

final readonly class UnitPartyPlan
{
    /**
     * @param  list<int>  $childAges
     * @param  list<array{night: UnitNight, charged: bool, changes: bool, price: NightPrice|null}>  $nights
     */
    private function __construct(
        public int $adults,
        public array $childAges,
        public string $before,
        public string $after,
        public array $nights,
        public ?string $refusal,
    ) {}

    /**
     * @param  list<int>  $childAges
     * @param  list<array{night: UnitNight, charged: bool, changes: bool, price: NightPrice|null}>  $nights
     */
    public static function planned(int $adults, array $childAges, string $before, string $after, array $nights): self
    {
        return new self($adults, $childAges, $before, $after, $nights, null);
    }

    public static function refused(string $code): self
    {
        return new self(0, [], '0.00', '0.00', [], $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
