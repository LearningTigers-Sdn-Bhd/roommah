<?php

declare(strict_types=1);

namespace App\Data\Payments;

use App\Models\Payments\GatewayRefund;

/**
 * A saved online refund, or the refusal that wrote nothing.
 */
final readonly class OnlineRefundResult
{
    private function __construct(
        public ?GatewayRefund $refund,
        public ?string $refusal,
        public bool $replayed,
    ) {}

    public static function requested(GatewayRefund $refund): self
    {
        return new self($refund, null, false);
    }

    public static function replayed(GatewayRefund $refund): self
    {
        return new self($refund, null, true);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, $refusal, false);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
