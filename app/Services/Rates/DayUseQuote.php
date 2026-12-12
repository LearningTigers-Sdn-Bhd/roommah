<?php

declare(strict_types=1);

namespace App\Services\Rates;

use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * The price of one day-use block, or a specific refusal reason with the affected date.
 */
final readonly class DayUseQuote
{
    private function __construct(
        public ?Money $amount,
        public ?string $refusal,
        public ?CarbonInterface $refusalDate,
    ) {}

    public static function quoted(Money $amount): self
    {
        return new self($amount, null, null);
    }

    public static function refused(string $reason, ?CarbonInterface $date = null): self
    {
        return new self(null, $reason, $date);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
