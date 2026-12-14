<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerPaymentStatus;
use App\Enums\Owners\OwnerStatementRowStatus;
use App\Enums\Owners\UnitOwnerKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One owner's month in the staff list: today's calculation, and where the issued statement stands.
 */
#[TypeScript]
final class OwnerStatementRowData extends Data
{
    /**
     * @param  list<string>  $units
     */
    public function __construct(
        public int $unitOwnerId,
        public string $ownerName,
        public UnitOwnerKind $kind,
        public array $units,
        public string $revenue,
        public string $costs,
        public string $ownerAmount,
        public string $operatorAmount,
        public OwnerStatementRowStatus $status,
        public ?OwnerPaymentStatus $paymentStatus,
        public ?int $revision,
        public ?string $issuedAt,
    ) {}
}
