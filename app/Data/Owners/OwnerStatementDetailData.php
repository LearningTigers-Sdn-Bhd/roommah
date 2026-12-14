<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerStatementRowStatus;
use App\Enums\Owners\UnitOwnerKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One owner's month for staff: the owner's own view plus the operator amount, revisions and payment history.
 */
#[TypeScript]
final class OwnerStatementDetailData extends Data
{
    /**
     * @param  list<array{revision: int, status: string, issuedAt: string, issuedBy: ?string, voidedAt: ?string, voidReason: ?string}>  $revisions
     * @param  list<OwnerPaymentData>  $payments
     * @param  array{revenue: string, costs: string, ownerAmount: string}|null  $differences
     */
    public function __construct(
        public int $ownerId,
        public UnitOwnerKind $kind,
        public StatementContentData $statement,
        public string $operatorAmount,
        public OwnerStatementRowStatus $status,
        public bool $isDraft,
        public bool $outOfDate,
        public ?array $differences,
        public ?int $selectedRevision,
        public ?int $latestRevision,
        public array $revisions,
        public ?OwnerPaymentData $payment,
        public array $payments,
    ) {}
}
