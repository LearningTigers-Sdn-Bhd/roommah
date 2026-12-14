<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\Payments\GatewayPayment;
use App\Models\Payments\Payment;
use Brick\Math\BigDecimal;

/**
 * What one cancelled unit gives back through Curlec, and the `payments` rows it gives back.
 */
final readonly class CancelledUnitShare
{
    /**
     * @param  list<array{payment: Payment, gatewayPayment: GatewayPayment, amount: string}>  $parts
     */
    public function __construct(
        public BigDecimal $held,
        public bool $isShort,
        public array $parts,
    ) {}

    /**
     * What the parts give back together.
     */
    public function amount(): BigDecimal
    {
        return array_reduce(
            $this->parts,
            static fn (BigDecimal $sum, array $part): BigDecimal => $sum->plus($part['amount']),
            BigDecimal::zero(),
        );
    }
}
