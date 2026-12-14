<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

/**
 * The answer of a credit check: allowed or not, with the figures behind it. `overBy` is 0.00 when allowed.
 */
final readonly class CreditCheckResult
{
    public function __construct(
        public bool $allowed,
        public string $exposure,
        public ?string $limit,
        public string $additional,
        public string $overBy,
    ) {}

    public function overLimit(): bool
    {
        return ! $this->allowed;
    }
}
