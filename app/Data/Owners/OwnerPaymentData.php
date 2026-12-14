<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerPaymentMethod;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Models\Owners\OwnerPayment;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One payment entry. The bank is the masked snapshot taken when the money left, never the full number.
 */
#[TypeScript]
final class OwnerPaymentData extends Data
{
    public function __construct(
        public OwnerPaymentStatus $status,
        public ?string $amount,
        public ?string $paidOn,
        public ?OwnerPaymentMethod $method,
        public ?string $reference,
        public ?string $note,
        public ?string $bankName,
        public ?string $accountNumberMasked,
        public string $recordedAt,
    ) {}

    public static function fromPayment(OwnerPayment $payment): self
    {
        return new self(
            status: $payment->status,
            amount: $payment->amount,
            paidOn: $payment->paid_on?->toDateString(),
            method: $payment->method,
            reference: $payment->reference,
            note: $payment->note,
            bankName: $payment->bank_snapshot['bank_name'] ?? null,
            accountNumberMasked: $payment->bank_snapshot['account_number'] ?? null,
            recordedAt: $payment->created_at->toDateString(),
        );
    }
}
