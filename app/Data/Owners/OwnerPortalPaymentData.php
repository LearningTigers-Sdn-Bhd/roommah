<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerPaymentMethod;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Models\Owners\OwnerPayment;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where an owner's payment stands. Never the internal note, the bank snapshot or who recorded it.
 */
#[TypeScript]
final class OwnerPortalPaymentData extends Data
{
    public function __construct(
        public OwnerPaymentStatus $status,
        public ?string $amount,
        public ?string $paidOn,
        public ?OwnerPaymentMethod $method,
        public ?string $reference,
    ) {}

    public static function fromPayment(?OwnerPayment $payment): self
    {
        return new self(
            status: $payment instanceof OwnerPayment ? $payment->status : OwnerPaymentStatus::Pending,
            amount: $payment?->amount,
            paidOn: $payment?->paid_on?->toDateString(),
            method: $payment?->method,
            reference: $payment?->reference,
        );
    }
}
