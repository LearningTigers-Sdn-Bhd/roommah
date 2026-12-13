<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CheckOutAsDayUsePreviewData extends Data
{
    /**
     * @param  list<array{id: int, name: string, price: string|null, disabledReason: string|null}>  $planOptions
     */
    public function __construct(
        public ?string $refusal,
        public ?string $date = null,
        public ?string $start = null,
        public ?string $end = null,
        public ?string $blockEnd = null,
        public int $hours = 0,
        public ?int $ratePlanId = null,
        public ?string $planPrice = null,
        public ?string $amount = null,
        public ?string $overrideAmount = null,
        public bool $midnightLimited = false,
        public array $planOptions = [],
        public ?UnitCheckOutPreviewData $settlement = null,
    ) {}

    public static function refused(string $refusal): self
    {
        return new self($refusal);
    }
}
