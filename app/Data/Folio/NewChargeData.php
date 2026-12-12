<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Brick\Math\BigDecimal;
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
        public ?string $notes = null,
        public ?int $manualBatchId = null,
    ) {}

    public function hasValidAmount(): bool
    {
        return preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $this->unitAmount) === 1
            && BigDecimal::of($this->unitAmount)->isPositive();
    }

    public function hasValidIdempotencyKey(): bool
    {
        return $this->unitAddOnId !== null || $this->idempotencyKey === null
            || preg_match('/\A(?:manual:)?[A-Za-z0-9_.-]{1,200}\z/', $this->idempotencyKey) === 1;
    }
}
