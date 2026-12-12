<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Raised inside a pricing strategy when a stay or block cannot be priced.
 */
final class QuoteRefused extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?CarbonInterface $date = null,
    ) {
        parent::__construct($reason);
    }
}
