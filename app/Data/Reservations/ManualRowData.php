<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use Spatie\LaravelData\Data;

final class ManualRowData extends Data
{
    /**
     * @param  list<int>|null  $taxIds
     */
    public function __construct(
        public string $key,
        public ManualRowType $type,
        public int $folioId,
        public string $serviceDate,
        public string $amount,
        public ?int $chargeItemId = null,
        public ?int $unitId = null,
        public ?string $description = null,
        public int $quantity = 1,
        public ?array $taxIds = null,
        public ?int $paymentMethodId = null,
        public ?PaymentPurpose $purpose = null,
        public ?string $reference = null,
        public ?int $paymentId = null,
        public ?string $notes = null,
    ) {}
}
