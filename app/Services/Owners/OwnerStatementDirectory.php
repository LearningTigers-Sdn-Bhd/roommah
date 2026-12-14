<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerStatementIndexData;
use App\Data\Owners\OwnerStatementRowData;
use App\Enums\Owners\OwnerPaymentStatus;
use App\Models\Owners\OwnerStatement;
use App\Models\Owners\PropertyCost;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The staff list of one month: every owner who held a unit, today's figures and where the issued statement stands.
 * One shared context serves every owner, so the queries do not grow with the number of owners.
 */
final class OwnerStatementDirectory
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDates,
        private readonly PropertyToday $propertyToday,
        private readonly OwnerStatementCalculator $calculator,
        private readonly OwnerPaymentReader $payments,
    ) {}

    public function businessDate(Property $property): CarbonImmutable
    {
        return $this->businessDates->date($property) ?? $this->propertyToday->date($property);
    }

    /**
     * Null when the requested month is not one this property can show.
     */
    public function index(Property $property, ?string $requested): ?OwnerStatementIndexData
    {
        $current = $this->businessDate($property)->startOfMonth();
        $lastCompleted = $current->subMonth();
        $first = RoomOwnerContract::query()->where('property_id', $property->id)->orderBy('starts_on')->value('starts_on');
        $first = $first === null ? $lastCompleted : CarbonImmutable::parse((string) $first)->startOfMonth();
        $month = $requested === null ? $lastCompleted : OwnerStatementMonth::parse($requested);

        if ($month === null || $month->greaterThan($current) || ($requested !== null && $month->lessThan($first) && ! $month->equalTo($lastCompleted))) {
            return null;
        }

        $owners = $this->owners($property, $month);
        $rows = $this->rows($property, $owners, $month, $this->businessDate($property));

        return new OwnerStatementIndexData(
            month: $month->format('Y-m'),
            defaultMonth: $lastCompleted->format('Y-m'),
            months: $this->months($current, min($first, $lastCompleted)),
            rows: $rows,
            totalRevenue: $this->sum($rows, 'revenue'),
            totalCosts: $this->sum($rows, 'costs'),
            totalOwnerAmount: $this->sum($rows, 'ownerAmount'),
            totalOperatorAmount: $this->sum($rows, 'operatorAmount'),
            unconfirmedNights: OwnerStatementMonth::isCompleted($month, $this->businessDate($property)) ? $this->unconfirmed($property, $owners, $month) : 0,
            costCount: PropertyCost::query()->where('property_id', $property->id)->appliesToMonth($month)->count(),
            currency: $property->settings->currency,
        );
    }

    /**
     * Owners who held a unit in the month, by name.
     *
     * @return Collection<int, UnitOwner>
     */
    public function owners(Property $property, CarbonImmutable $month): Collection
    {
        $ids = RoomOwnerContract::query()
            ->where('property_id', $property->id)
            ->whereDate('starts_on', '<=', $month->endOfMonth()->toDateString())
            ->where(fn ($ends) => $ends->whereNull('ends_on')->orWhereDate('ends_on', '>=', $month->startOfMonth()->toDateString()))
            ->pluck('unit_owner_id')->unique()->values()->all();

        return UnitOwner::query()->where('property_id', $property->id)->whereIn('id', $ids)->orderByRaw('lower(name)')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, UnitOwner>  $owners
     * @return list<OwnerStatementRowData>
     */
    public function rows(Property $property, Collection $owners, CarbonImmutable $month, CarbonImmutable $businessDate): array
    {
        $figures = $this->calculator->forOwners($property->id, array_values($owners->all()), $month);
        $latest = OwnerStatement::query()->where('property_id', $property->id)->forMonth($month)
            ->select(['id', 'property_id', 'unit_owner_id', 'month', 'revision', 'status', 'revenue_base', 'total_revenue', 'total_costs', 'owner_amount', 'issued_at'])
            ->orderByDesc('revision')->get()->unique('unit_owner_id')->keyBy('unit_owner_id');
        $payments = $this->payments->latestForMonth($property->id, $month);
        $rows = [];

        foreach ($owners as $owner) {
            $own = $figures[$owner->id];
            $statement = $latest->get($owner->id);
            $differences = $statement?->status->value === 'issued' ? StatementDifferences::between($own, $statement) : null;

            $rows[] = new OwnerStatementRowData(
                unitOwnerId: $owner->id,
                ownerName: $owner->name,
                kind: $owner->kind,
                units: array_values(array_unique(array_map(static fn ($line): string => $line->roomNumber, $own->lines))),
                revenue: $own->revenue,
                costs: $own->costs,
                ownerAmount: $own->ownerAmount,
                operatorAmount: $own->operatorAmount,
                status: StatementDifferences::status($month, $businessDate, $statement, $differences),
                paymentStatus: $statement?->status->value === 'issued' ? ($payments->get($owner->id)->status ?? OwnerPaymentStatus::Pending) : null,
                revision: $statement?->revision,
                issuedAt: $statement?->issued_at->toDateString(),
            );
        }

        return $rows;
    }

    /**
     * @param  list<OwnerStatementRowData>  $rows
     */
    private function sum(array $rows, string $field): string
    {
        return (string) array_reduce($rows, static fn (BigDecimal $sum, OwnerStatementRowData $row): BigDecimal => $sum->plus($row->{$field}), BigDecimal::zero()->toScale(2));
    }

    /**
     * @return list<array{value: string, label: string, inProgress: bool}>
     */
    private function months(CarbonImmutable $current, CarbonImmutable $first): array
    {
        $months = [];

        for ($month = $current; $month->greaterThanOrEqualTo($first); $month = $month->subMonth()) {
            $months[] = ['value' => $month->format('Y-m'), 'label' => $month->translatedFormat('F Y'), 'inProgress' => $month->equalTo($current)];
        }

        return $months;
    }

    /**
     * @param  Collection<int, UnitOwner>  $owners
     */
    private function unconfirmed(Property $property, Collection $owners, CarbonImmutable $month): int
    {
        if ($owners->isEmpty()) {
            return 0;
        }

        return UnitOwnerScope::nightsFor($property->id, array_values($owners->pluck('id')->all()))
            ->where('reservation_units.status', 'confirmed')
            ->whereBetween('unit_nights.date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->count();
    }
}
