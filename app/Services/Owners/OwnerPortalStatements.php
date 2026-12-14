<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerPortalPaymentData;
use App\Data\Owners\OwnerPortalStatementData;
use App\Data\Owners\StatementContentData;
use App\Models\Owners\OwnerPayment;
use App\Models\Owners\OwnerStatement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The statements an owner may read: their own latest issued revision of each month. Drafts, superseded and voided
 * revisions are never visible. The operator amount is not selected.
 */
final class OwnerPortalStatements
{
    /** @var list<string> */
    private const array COLUMNS = ['id', 'property_id', 'unit_owner_id', 'month', 'revision', 'status', 'owner_amount', 'currency', 'snapshot', 'issued_at'];

    public function __construct(private readonly OwnerPaymentReader $payments) {}

    /**
     * @return list<OwnerPortalStatementData>
     */
    public function list(UnitOwnerScope $scope): array
    {
        $statements = $this->issued($scope)->orderByDesc('month')->get(array_diff(self::COLUMNS, ['snapshot']));
        $payments = OwnerPayment::query()
            ->where('property_id', $scope->propertyId())
            ->where('unit_owner_id', $scope->owner()->id)
            ->whereIn('month', $statements->pluck('month')->map(static fn (CarbonImmutable $month): string => $month->toDateString())->all())
            ->orderByDesc('id')
            ->get()
            ->unique(static fn (OwnerPayment $payment): string => $payment->month->toDateString())
            ->keyBy(static fn (OwnerPayment $payment): string => $payment->month->toDateString());

        return array_values($statements->map(static fn (OwnerStatement $statement): OwnerPortalStatementData => OwnerPortalStatementData::fromStatement(
            $statement,
            OwnerPortalPaymentData::fromPayment($payments->get($statement->month->toDateString())),
        ))->all());
    }

    /**
     * @return array{statement: StatementContentData, payment: OwnerPortalPaymentData, revision: int}|null
     */
    public function find(UnitOwnerScope $scope, ?CarbonImmutable $month): ?array
    {
        if (! $month instanceof CarbonImmutable) {
            return null;
        }

        $statement = $this->issued($scope)->forMonth($month)->first(self::COLUMNS);

        if (! $statement instanceof OwnerStatement) {
            return null;
        }

        return [
            'statement' => StatementContentData::fromSnapshot($statement->snapshot),
            'payment' => OwnerPortalPaymentData::fromPayment($this->payments->history($scope->owner(), $month)->first()),
            'revision' => $statement->revision,
        ];
    }

    /**
     * The issued revision of a month for the PDF, or null when the owner has none.
     */
    public function issuedFor(UnitOwnerScope $scope, ?CarbonImmutable $month): ?OwnerStatement
    {
        return $month instanceof CarbonImmutable ? $this->issued($scope)->forMonth($month)->first() : null;
    }

    /**
     * @return Builder<OwnerStatement>
     */
    private function issued(UnitOwnerScope $scope): Builder
    {
        return OwnerStatement::query()
            ->where('property_id', $scope->propertyId())
            ->where('unit_owner_id', $scope->owner()->id)
            ->issued();
    }
}
