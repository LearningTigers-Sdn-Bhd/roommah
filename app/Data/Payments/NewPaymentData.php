<?php

declare(strict_types=1);

namespace App\Data\Payments;

use App\Enums\Payments\PaymentPurpose;
use Spatie\LaravelData\Data;

final class NewPaymentData extends Data
{
    public function __construct(
        public int $paymentMethodId,
        public PaymentPurpose $purpose,
        public string $amount,
        public ?string $reference,
        public string $idempotencyKey,
        public ?string $serviceDate = null,
        public ?string $receivedOn = null,
        public ?string $notes = null,
        public bool $allowOtaCollected = false,
        public bool $allowOnline = false,
        public bool $guestPaysTaxes = false,
        public bool $paysUnitFolioCharges = false,
        public ?int $manualBatchId = null,
    ) {}
}
