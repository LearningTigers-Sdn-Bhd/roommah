<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

/**
 * What a cancellation asked Curlec to give back.
 */
final readonly class CancelledUnitsRefundResult
{
    private function __construct(
        public ?string $amount,
        public ?string $refusal,
    ) {}

    public static function requested(string $amount): self
    {
        return new self($amount, null);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, $refusal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
