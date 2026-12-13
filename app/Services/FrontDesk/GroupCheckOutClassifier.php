<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Classifies reservation units for group check-out eligibility and calculates movable charge totals.
 */
final class GroupCheckOutClassifier
{
    public const string KIND_READY = 'ready';

    public const string KIND_DEPARTS_LATER = 'departs_later';

    public const string KIND_CHARGED_ELSEWHERE = 'charged_elsewhere';

    public const string KIND_OUT = 'out';

    public const string KIND_NOT_ARRIVED = 'not_arrived';

    public const string KIND_CANCELLED = 'cancelled';

    public function __construct(
        private CheckOutSettlement $checkOutSettlement,
        private StayDay $stayDay,
    ) {}

    public static function selectable(string $kind): bool
    {
        return in_array($kind, [self::KIND_READY, self::KIND_OUT, self::KIND_CANCELLED], true);
    }

    public function kind(ReservationUnit $unit, CarbonImmutable $businessDate): string
    {
        return match ($unit->status) {
            UnitStatus::Confirmed => self::KIND_NOT_ARRIVED,
            UnitStatus::CheckedOut => self::KIND_OUT,
            UnitStatus::Cancelled, UnitStatus::NoShow => self::KIND_CANCELLED,
            UnitStatus::CheckedIn => $this->checkedInKind($unit, $businessDate),
        };
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     */
    public function isOffered(Collection $units): bool
    {
        if ($units->count() < 2) {
            return false;
        }

        if ($units->contains(static fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::CheckedIn)) {
            return true;
        }

        $propertyId = $units->firstOrFail()->property_id;

        return Folio::query()->where('property_id', $propertyId)
            ->whereIn('reservation_unit_id', $units->pluck('id')->all())
            ->where('type', FolioType::Unit->value)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->whereIn('id', FolioLine::query()->where('property_id', $propertyId)->select('folio_id')->groupBy('folio_id')->havingRaw('SUM(amount) <> 0'))
            ->exists();
    }

    /**
     * Total of movable charge trees (parent + active children on open unit folios).
     *
     * @param  Collection<int, Folio>  $folios
     */
    public function movableTotal(Collection $folios): BigDecimal
    {
        $parents = $this->checkOutSettlement->movableLines($folios);

        if ($parents->isEmpty()) {
            return BigDecimal::zero();
        }

        $parentIds = $parents->pluck('id')->all();
        $openFolioIds = $folios->where('status', FolioStatus::Open)->pluck('id')->all();

        $children = FolioLine::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openFolioIds)
            ->whereIn('parent_line_id', $parentIds)
            ->get();

        $reversedIds = FolioLine::query()
            ->where('property_id', $folios->firstOrFail()->property_id)->whereIn('folio_id', $openFolioIds)
            ->whereNotNull('reversal_of_id')
            ->pluck('reversal_of_id')
            ->flip();

        $total = $parents->reduce(
            static fn (BigDecimal $sum, FolioLine $line): BigDecimal => $sum->plus((string) $line->amount),
            BigDecimal::zero(),
        );

        return $children->reduce(
            static fn (BigDecimal $sum, FolioLine $child): BigDecimal => $reversedIds->has($child->id)
                ? $sum
                : $sum->plus((string) $child->amount),
            $total,
        );
    }

    private function checkedInKind(ReservationUnit $unit, CarbonImmutable $businessDate): string
    {
        $stayDay = $unit->stay_type === StayType::DayUse
            ? $businessDate->toDateString()
            : $this->stayDay->forCheckOut($unit->property, $businessDate)->toDateString();

        if ($unit->departure_date->toDateString() > $stayDay) {
            return self::KIND_DEPARTS_LATER;
        }

        if ($this->checkOutSettlement->incomingScheduled($unit, $this->checkOutSettlement->folios($unit)) !== []) {
            return self::KIND_CHARGED_ELSEWHERE;
        }

        return self::KIND_READY;
    }
}
