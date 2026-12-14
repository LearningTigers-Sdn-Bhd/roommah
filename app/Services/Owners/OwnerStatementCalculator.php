<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Enums\Reservations\BookingSourceType;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\PropertySetting;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;

/**
 * The only code that does owner statement arithmetic. Drafts, the statement list, issuing, the PDF, the portal and the
 * forecast all read its figures.
 *
 * Per ownership and month: revenue is the sum of the nights' stored amounts, less the OTA commission after OTA, rounded
 * once to the sen. Costs are the ownership's exact shares from `CostAllocator`. Net is revenue less costs and may be
 * negative. The owner amount is the net times the share, rounded half away from zero. The operator amount is the net
 * less the owner amount, so the two always add up. Totals are sums of the rounded lines.
 *
 * Any number of owners are calculated together with the same queries, and one owner is the same calculation for a
 * list of one, so the two can never differ.
 */
final class OwnerStatementCalculator
{
    public function __construct(private readonly CostAllocator $allocator) {}

    public function context(int $propertyId, CarbonImmutable $month, ?OwnerRevenueBase $base = null): StatementContext
    {
        return new StatementContext(
            $base ?? $this->revenueBase($propertyId),
            $this->allocator->prepare($propertyId, $month),
        );
    }

    public function forOwner(UnitOwner $owner, CarbonImmutable $month, ?StatementContext $context = null): StatementFigures
    {
        return $this->forOwners($owner->property_id, [$owner], $month, $context)[$owner->id];
    }

    /**
     * @param  list<UnitOwner>  $owners
     * @return array<int, StatementFigures> Indexed by owner ID.
     */
    public function forOwners(int $propertyId, array $owners, CarbonImmutable $month, ?StatementContext $context = null): array
    {
        $month = $month->startOfMonth();
        $context ??= $this->context($propertyId, $month);
        $ownerIds = array_map(static fn (UnitOwner $owner): int => $owner->id, $owners);
        $contracts = UnitOwnerScope::contractsFor($propertyId, $ownerIds, $month)->groupBy('unit_owner_id');
        $booked = $this->booked($propertyId, $ownerIds, $month, $context->base);
        $figures = [];

        foreach ($ownerIds as $ownerId) {
            $lines = [];
            foreach ($contracts->get($ownerId, []) as $contract) {
                $lines[] = $this->line($contract, $month, $context, $booked[$contract->id] ?? ['nights' => 0, 'revenue' => BigInteger::zero()]);
            }
            $figures[$ownerId] = $this->total($month, $context->base, $lines);
        }

        return $figures;
    }

    /**
     * The current month and the months after it, from bookings already made and the costs already recorded. Nothing is
     * stored.
     *
     * @return list<StatementFigures>
     */
    public function forecast(UnitOwner $owner, CarbonImmutable $from, int $months = 12): array
    {
        $base = $this->revenueBase($owner->property_id);
        $forecast = [];

        for ($offset = 0; $offset < $months; $offset++) {
            $month = $from->startOfMonth()->addMonths($offset);
            $forecast[] = $this->forOwner($owner, $month, $this->context($owner->property_id, $month, $base));
        }

        return $forecast;
    }

    private function revenueBase(int $propertyId): OwnerRevenueBase
    {
        return PropertySetting::query()->where('property_id', $propertyId)->value('owner_revenue_base') ?? OwnerRevenueBase::BeforeOta;
    }

    /**
     * @param  array{nights: int, revenue: BigInteger}  $booked
     */
    private function line(RoomOwnerContract $contract, CarbonImmutable $month, StatementContext $context, array $booked): StatementLineFigures
    {
        $last = $month->endOfMonth()->startOfDay();
        $from = max($month, $contract->starts_on);
        $to = $contract->ends_on === null ? $last : min($last, $contract->ends_on);
        $costs = [];
        $costsTotal = BigInteger::zero();

        foreach ($context->costs->sharesOf($contract->id) as $share) {
            $costsTotal = $costsTotal->plus($share->cents);
            $costs[] = ['name' => $share->name, 'category' => $share->category, 'amount' => self::money($share->cents)];
        }

        $net = $booked['revenue']->minus($costsTotal);
        $shareBasisPoints = BigDecimal::of($contract->owner_share_percent)->toScale(2)->getUnscaledValue();
        $ownerAmount = $net->multipliedBy($shareBasisPoints)->dividedBy(10_000, RoundingMode::HalfUp);

        return new StatementLineFigures(
            ownershipId: $contract->id,
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            ownedFrom: $from,
            ownedTo: $to,
            nights: $booked['nights'],
            revenue: self::money($booked['revenue']),
            costs: $costs,
            costsTotal: self::money($costsTotal),
            net: self::money($net),
            sharePercent: $contract->owner_share_percent,
            ownerAmount: self::money($ownerAmount),
        );
    }

    /**
     * @param  list<StatementLineFigures>  $lines
     */
    private function total(CarbonImmutable $month, OwnerRevenueBase $base, array $lines): StatementFigures
    {
        $revenue = $costs = $owner = BigInteger::zero();

        foreach ($lines as $line) {
            $revenue = $revenue->plus(self::cents($line->revenue));
            $costs = $costs->plus(self::cents($line->costsTotal));
            $owner = $owner->plus(self::cents($line->ownerAmount));
        }

        $net = $revenue->minus($costs);

        return new StatementFigures($month, $base, $lines, self::money($revenue), self::money($costs), self::money($net), self::money($owner), self::money($net->minus($owner)));
    }

    /**
     * Nights and revenue of every ownership in the month in two figures: a count and the sum of the stored amounts,
     * less the OTA commission after OTA. The sum is exact, and rounded once to the sen.
     *
     * @param  list<int>  $ownerIds
     * @return array<int, array{nights: int, revenue: BigInteger}>
     */
    private function booked(int $propertyId, array $ownerIds, CarbonImmutable $month, OwnerRevenueBase $base): array
    {
        $query = UnitOwnerScope::nightsFor($propertyId, $ownerIds)
            ->whereBetween('unit_nights.date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->groupBy('room_owner_contracts.id')
            ->selectRaw('room_owner_contracts.id as ownership_id, count(*) as nights');

        if ($base === OwnerRevenueBase::AfterOta) {
            $query->leftJoin('reservations', fn (JoinClause $join) => $join
                ->on('reservations.id', '=', 'reservation_units.reservation_id')
                ->where('reservations.property_id', $propertyId))
                ->leftJoin('booking_sources', fn (JoinClause $join) => $join
                    ->on('booking_sources.id', '=', 'reservations.booking_source_id')
                    ->where('booking_sources.property_id', $propertyId)
                    ->where('booking_sources.type', BookingSourceType::Ota->value))
                ->selectRaw('sum(unit_nights.amount * (100 - coalesce(booking_sources.ota_commission_percent, 0))) as scaled');
        } else {
            $query->selectRaw('sum(unit_nights.amount * 100) as scaled');
        }

        $booked = [];
        foreach ($query->get() as $row) {
            $booked[(int) $row->ownership_id] = [
                'nights' => (int) $row->nights,
                'revenue' => BigDecimal::of((string) $row->scaled)->dividedBy(100, 2, RoundingMode::HalfUp)->getUnscaledValue(),
            ];
        }

        return $booked;
    }

    private static function money(BigInteger $cents): string
    {
        return (string) BigDecimal::ofUnscaledValue($cents, 2);
    }

    private static function cents(string $money): BigInteger
    {
        return BigDecimal::of($money)->toScale(2)->getUnscaledValue();
    }
}
