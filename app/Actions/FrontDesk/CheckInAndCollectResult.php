<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Models\Payments\Payment;

final readonly class CheckInAndCollectResult
{
    /**
     * @param  list<Payment>  $payments
     */
    public function __construct(
        public UnitStayResult $stay,
        public array $payments = [],
        public ?string $paymentRefusal = null,
    ) {}

    public function isRefused(): bool
    {
        return $this->stay->isRefused() || $this->paymentRefusal !== null;
    }
}
