<?php

declare(strict_types=1);

namespace App\Services\Folio;

use Brick\Money\Money;

/**
 * A discount adjustment child line posted alongside a charge line.
 */
final readonly class QuotedDiscount
{
    public function __construct(
        public string $key,
        public ?int $transactionCodeId,
        public string $description,
        public Money $amount,
    ) {}
}
