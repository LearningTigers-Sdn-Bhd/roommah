<?php

declare(strict_types=1);

namespace App\Services\Companies\Contracts;

/**
 * The answer of a credit limit check, with the figures behind it. `overBy` is 0.00 when allowed.
 */
final readonly class CreditLimitResult
{
    public function __construct(
        public bool $allowed,
        public string $exposure,
        public ?string $limit,
        public string $additional,
        public string $overBy,
    ) {}

    public function isRefused(): bool
    {
        return ! $this->allowed;
    }
}
