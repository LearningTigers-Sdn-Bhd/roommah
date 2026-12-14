<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerPaymentData;
use App\Data\Owners\OwnerStatementDetailData;
use App\Data\Owners\StatementContentData;
use App\Enums\Owners\OwnerStatementStatus;
use App\Models\Owners\OwnerPayment;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * One owner's month for staff: the issued statement from its frozen snapshot, or a draft from today's calculation.
 */
final class OwnerStatementDetail
{
    public function __construct(
        private readonly OwnerStatementDirectory $directory,
        private readonly OwnerStatementCalculator $calculator,
        private readonly OwnerPaymentReader $payments,
    ) {}

    /**
     * Null when the month is in the future, the revision does not exist, or the owner held nothing and has no statement.
     */
    public function for(Property $property, UnitOwner $owner, CarbonImmutable $month, ?int $revision): ?OwnerStatementDetailData
    {
        $businessDate = $this->directory->businessDate($property);

        if ($month->greaterThan($businessDate->startOfMonth())) {
            return null;
        }

        $rows = OwnerStatement::query()->where('property_id', $property->id)->where('unit_owner_id', $owner->id)->forMonth($month)
            ->with('issuer:id,name')->orderByDesc('revision')->get();
        $issued = $rows->firstWhere('status', OwnerStatementStatus::Issued);
        $selected = $revision === null ? $issued : $rows->firstWhere('revision', $revision);
        $figures = $this->calculator->forOwner($owner, $month);

        if (($revision !== null && $selected === null) || ($selected === null && $rows->isEmpty() && $figures->lines === [])) {
            return null;
        }

        $differences = $selected !== null && $selected->is($issued) ? StatementDifferences::between($figures, $selected) : null;
        $snapshot = $selected !== null
            ? $selected->snapshot
            : StatementSnapshot::build($property, $owner, $figures, $property->settings->currency);
        $history = $this->payments->history($owner, $month);

        return new OwnerStatementDetailData(
            ownerId: $owner->id,
            kind: $owner->kind,
            statement: StatementContentData::fromSnapshot($snapshot),
            operatorAmount: $selected !== null ? $selected->operator_amount : $figures->operatorAmount,
            status: StatementDifferences::status($month, $businessDate, $rows->first(), $differences),
            isDraft: $selected === null,
            outOfDate: $differences !== null,
            differences: $differences,
            selectedRevision: $selected?->revision,
            latestRevision: $rows->first()?->revision,
            revisions: array_values($rows->map(static fn (OwnerStatement $row): array => [
                'revision' => $row->revision,
                'status' => $row->status->value,
                'issuedAt' => $row->issued_at->toDateString(),
                'issuedBy' => $row->issuer?->name,
                'voidedAt' => $row->voided_at?->toDateString(),
                'voidReason' => $row->void_reason,
            ])->all()),
            payment: $history->isEmpty() ? null : OwnerPaymentData::fromPayment($history->first()),
            payments: array_values($history->map(static fn (OwnerPayment $payment): OwnerPaymentData => OwnerPaymentData::fromPayment($payment))->all()),
        );
    }
}
