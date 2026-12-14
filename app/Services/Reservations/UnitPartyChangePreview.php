<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Math\BigDecimal;

/**
 * Shared preview and write plan for changing a unit's adult/child party counts and ages.
 */
final class UnitPartyChangePreview
{
    public const string REFUSAL_UNIT_NOT_OPEN = 'unit_not_open';

    public const string REFUSAL_DAY_USE = 'day_use_unit';

    public const string REFUSAL_BED_UNIT = 'bed_unit';

    public const string REFUSAL_TOO_MANY_GUESTS = 'too_many_guests';

    public const string REFUSAL_BELOW_ATTACHED_GUESTS = 'below_attached_guests';

    public const string REFUSAL_NOTHING_CHANGED = 'nothing_changed';

    public const string REFUSAL_PREVIEW_STALE = 'preview_stale';

    public function __construct(private RateQuoteService $rateQuoteService) {}

    /**
     * @param  list<int>  $childAges
     */
    public function plan(ReservationUnit $unit, int $adults, array $childAges, bool $fromChannel = false): UnitPartyPlan
    {
        if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
            return UnitPartyPlan::refused(self::REFUSAL_UNIT_NOT_OPEN);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return UnitPartyPlan::refused(self::REFUSAL_DAY_USE);
        }

        $unit->loadMissing('roomType', 'ratePlan', 'childAges');

        if ($unit->roomType->sell_unit === SellUnit::Bed) {
            return UnitPartyPlan::refused(self::REFUSAL_BED_UNIT);
        }

        if ($fromChannel) {
            if ($adults < 1 && count($childAges) !== 1) {
                return UnitPartyPlan::refused(self::REFUSAL_TOO_MANY_GUESTS);
            }
        } else {
            if ($adults < 1 || $adults > $unit->roomType->max_adults || count($childAges) > $unit->roomType->max_children) {
                return UnitPartyPlan::refused(self::REFUSAL_TOO_MANY_GUESTS);
            }

            $attached = $unit->guests()->count();

            if ($attached > $adults + count($childAges)) {
                return UnitPartyPlan::refused(self::REFUSAL_BELOW_ATTACHED_GUESTS);
            }
        }

        $sortedNew = $childAges;
        sort($sortedNew);
        $sortedOld = $unit->childAges->pluck('age')->map(static fn (mixed $a): int => (int) $a)->sort()->values()->all();

        if ($adults === $unit->adults && $sortedNew === $sortedOld) {
            return UnitPartyPlan::refused(self::REFUSAL_NOTHING_CHANGED);
        }

        $nights = $unit->nights()->orderBy('date')->get();
        $chargedKeys = FolioLine::query()
            ->where('property_id', $unit->property_id)
            ->whereIn('idempotency_key', $nights->map(static fn (UnitNight $n): string => 'night:'.$n->id)->all())
            ->pluck('idempotency_key')
            ->flip();

        $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
            $unit->ratePlan,
            $unit->roomType,
            $unit->arrival_date,
            $unit->departure_date,
            $adults,
            $sortedNew,
            1,
        ));

        if ($quote->isRefused()) {
            if (! $fromChannel) {
                return UnitPartyPlan::refused((string) $quote->refusal);
            }

            $quotedByDate = [];
        } else {
            $quotedByDate = [];

            foreach ($quote->nights as $quotedNight) {
                $quotedByDate[$quotedNight->date->toDateString()] = $quotedNight;
            }
        }

        $before = BigDecimal::zero();
        $after = BigDecimal::zero();
        $rows = [];

        foreach ($nights as $night) {
            $before = $before->plus($night->amount);
            $charged = $chargedKeys->has('night:'.$night->id);
            $quoted = $quotedByDate[$night->date->toDateString()] ?? null;
            $changes = ! $charged && $night->override_amount === null && $quoted !== null;
            $newAmount = $changes ? (string) $quoted->net()->getAmount() : $night->amount;
            $after = $after->plus($newAmount);

            $rows[] = [
                'night' => $night,
                'charged' => $charged,
                'changes' => $changes,
                'price' => $quoted,
            ];
        }

        return UnitPartyPlan::planned(
            adults: $adults,
            childAges: $sortedNew,
            before: $before->toScale(2)->__toString(),
            after: $after->toScale(2)->__toString(),
            nights: $rows,
        );
    }
}
