<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use App\Models\Reservations\UnitNight;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StayDatePlanData extends Data
{
    /**
     * @param  list<CarbonImmutable>  $addedNights
     * @param  array<string, array{base_amount: string, extra_amount: string, supplement_amount: string, discount_amount: string, amount: string, override_amount?: string|null}>  $prices
     */
    public function __construct(
        public ?string $refusal,
        public string $previousTotal = '0.00',
        public string $newTotal = '0.00',
        public bool $restricted = false,
        public bool $arrivedEarlier = false,
        public string $fingerprint = '',
        public array $addedNights = [],
        public array $prices = [],
        public ?UnitNight $template = null,
        public bool $overCapacity = false,
    ) {}

    public static function refused(string $refusal): self
    {
        return new self($refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
