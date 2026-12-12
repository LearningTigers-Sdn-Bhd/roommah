<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;

final class NewChargeData extends Data
{
    /**
     * @param  list<int>|null  $taxIds
     */
    public function __construct(
        public ?int $chargeItemId,
        public ?int $transactionCodeId,
        public ?string $description,
        public int $quantity,
        public string $unitAmount,
        public ?string $idempotencyKey = null,
        public ?int $unitAddOnId = null,
        public ?int $folioId = null,
        public bool $ownFolio = false,
        public ?string $serviceDate = null,
        public ?array $taxIds = null,
    ) {}
}
