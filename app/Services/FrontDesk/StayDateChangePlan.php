<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Data\FrontDesk\StayDatePlanData;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Shared stateless planner for stay date changes: validates rules, availability, restrictions,
 * quotes added runs via RateQuoteService while preserving kept nights & overrides, and builds a fingerprint.
 */
final class StayDateChangePlan
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private ArrivedEarlier $arrivedEarlier,
        private RestrictionCheck $restrictionCheck,
        private AvailabilityService $availability,
        private RateQuoteService $rateQuoteService,
    ) {}

    public function plan(
        ReservationUnit $unit,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        ?string $restrictionOverrideReason = null,
        bool $allowArrivedEarlier = false,
        bool $fromChannel = false,
    ): StayDatePlanData {
        if (! in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_DAY_USE_UNIT);
        }

        $property = $unit->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $newArrival = CarbonImmutable::instance($arrival)->startOfDay();
        $newDeparture = CarbonImmutable::instance($departure)->startOfDay();
        $oldArrival = $unit->arrival_date->toImmutable()->startOfDay();
        $oldDeparture = $unit->departure_date->toImmutable()->startOfDay();

        if ($newDeparture->lte($newArrival)) {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_INVALID_STAY);
        }

        if ($newArrival->equalTo($oldArrival) && $newDeparture->equalTo($oldDeparture)) {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_DATES_UNCHANGED);
        }

        if ($unit->status === UnitStatus::CheckedIn) {
            if (! $newArrival->equalTo($oldArrival)) {
                return StayDatePlanData::refused(UnitStayResult::REFUSAL_ARRIVAL_LOCKED);
            }

            if ($newDeparture->lt($businessDate)) {
                return StayDatePlanData::refused(UnitStayResult::REFUSAL_DEPARTURE_IN_PAST);
            }
        } elseif (! $fromChannel && ! $newArrival->equalTo($oldArrival) && $newArrival->lt($businessDate)) {
            if (! $allowArrivedEarlier || ! $this->arrivedEarlier->applies($unit, $newArrival, $businessDate)) {
                return StayDatePlanData::refused(UnitStayResult::REFUSAL_ARRIVAL_IN_PAST);
            }

            if ($this->arrivedEarlier->endedBeforeToday($newDeparture, $businessDate)) {
                return StayDatePlanData::refused(UnitStayResult::REFUSAL_ENDED_BEFORE_TODAY);
            }
        }

        $template = $allowArrivedEarlier && $this->arrivedEarlier->applies($unit, $newArrival, $businessDate)
            ? $unit->nights()->orderBy('date')->first()
            : null;

        $ratePlan = $unit->ratePlan()->firstOrFail();
        $roomType = RoomType::query()->where('property_id', $unit->property_id)->findOrFail($unit->room_type_id);
        $addedNights = $this->addedNights($newArrival, $newDeparture, $oldArrival, $oldDeparture);
        $quotedNights = $template === null
            ? $addedNights
            : array_values(array_filter($addedNights, static fn (CarbonImmutable $n): bool => $n->gte($oldArrival)));

        $restricted = ! $fromChannel && $quotedNights !== [] && $this->restrictionCheck->violations(
            $property->id,
            $ratePlan->id,
            $roomType->id,
            $template === null ? $newArrival : $oldArrival,
            $newDeparture,
        ) !== [];

        if ($restricted && trim((string) $restrictionOverrideReason) === '') {
            return StayDatePlanData::refused(UnitStayResult::REFUSAL_RESTRICTED);
        }

        $overCapacity = false;

        if ($addedNights !== []) {
            $addedStrings = array_map(static fn (CarbonImmutable $d): string => $d->toDateString(), $addedNights);
            $soldOut = array_find(
                $this->availability->nights($roomType, $newArrival, $newDeparture),
                static fn (NightAvailability $n): bool => $n->available < 1 && in_array($n->date->toDateString(), $addedStrings, true),
            );

            if ($soldOut !== null) {
                if (! $fromChannel) {
                    return StayDatePlanData::refused(UnitStayResult::REFUSAL_NOT_AVAILABLE);
                }

                $overCapacity = true;
            }
        }

        $prices = [];
        if (($ratePlan->fixed_nights !== null || $ratePlan->is_complimentary) && DB::table('package_stays')->where('property_id', $unit->property_id)->where('reservation_id', $unit->reservation_id)->exists()) {
            if ($oldArrival->diffInDays($oldDeparture) !== $newArrival->diffInDays($newDeparture)) {
                return StayDatePlanData::refused('stay_length_mismatch');
            }
            $stored = $unit->nights()->orderBy('date')->get();
            if (FolioLine::query()->where('property_id', $unit->property_id)->where('source_type', (new UnitNight)->getMorphClass())->whereIn('source_id', $stored->modelKeys())->exists()) {
                return StayDatePlanData::refused('package_nights_charged');
            }
            foreach ($stored as $index => $night) {
                $prices[$newArrival->addDays($index)->toDateString()] = $night->only(['base_amount', 'extra_amount', 'supplement_amount', 'discount_amount', 'amount', 'override_amount']);
            }
            $quotedNights = [];
        }
        $childAges = array_values($unit->childAges()->pluck('age')->map(static fn (mixed $a): int => (int) $a)->all());

        foreach ($this->runs($quotedNights) as $run) {
            $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                $ratePlan,
                $roomType,
                $run[0],
                $run[array_key_last($run)]->addDay(),
                $unit->adults,
                $childAges,
                1,
            ));

            if ($quote->isRefused()) {
                if (! $fromChannel) {
                    return StayDatePlanData::refused((string) $quote->refusal);
                }

                foreach ($run as $date) {
                    $prices[$date->toDateString()] = [
                        'base_amount' => '0.00',
                        'extra_amount' => '0.00',
                        'supplement_amount' => '0.00',
                        'discount_amount' => '0.00',
                        'amount' => '0.00',
                    ];
                }

                continue;
            }

            foreach ($quote->nights as $price) {
                $prices[$price->date->toDateString()] = [
                    'base_amount' => (string) $price->base->getAmount(),
                    'extra_amount' => (string) $price->extra->getAmount(),
                    'supplement_amount' => (string) $price->supplement->getAmount(),
                    'discount_amount' => (string) $price->discountAmount->getAmount(),
                    'amount' => (string) $price->net()->getAmount(),
                ];
            }
        }

        $existingNights = $unit->nights()->orderBy('date')->get();
        $previousTotal = $existingNights->reduce(
            static fn (BigDecimal $sum, UnitNight $n): BigDecimal => $sum->plus((string) $n->amount),
            BigDecimal::zero(),
        );
        $keptTotal = $existingNights
            ->filter(static fn (UnitNight $n): bool => $n->date->toImmutable()->gte($newArrival) && $n->date->toImmutable()->lt($newDeparture))
            ->reduce(static fn (BigDecimal $sum, UnitNight $n): BigDecimal => $sum->plus((string) $n->amount), BigDecimal::zero());
        $addedTotal = array_reduce(
            $addedNights,
            static fn (BigDecimal $sum, CarbonImmutable $d): BigDecimal => $sum->plus(
                $prices[$d->toDateString()]['amount'] ?? ($template !== null ? (string) $template->amount : '0.00'),
            ),
            BigDecimal::zero(),
        );
        $newTotal = isset($stored) ? $previousTotal : $keptTotal->plus($addedTotal);

        $fingerprint = hash('sha256', json_encode([
            'unit' => $unit->id,
            'status' => $unit->status->value,
            'oldArrival' => $oldArrival->toDateString(),
            'oldDeparture' => $oldDeparture->toDateString(),
            'newArrival' => $newArrival->toDateString(),
            'newDeparture' => $newDeparture->toDateString(),
            'newTotal' => (string) $newTotal->toScale(2),
        ], JSON_THROW_ON_ERROR));

        return new StayDatePlanData(
            refusal: null,
            previousTotal: (string) $previousTotal->toScale(2),
            newTotal: (string) $newTotal->toScale(2),
            restricted: $restricted,
            arrivedEarlier: $template !== null,
            fingerprint: $fingerprint,
            addedNights: $addedNights,
            prices: $prices,
            template: $template,
            overCapacity: $overCapacity,
        );
    }

    /**
     * @param  list<CarbonImmutable>  $dates
     * @return list<non-empty-list<CarbonImmutable>>
     */
    public function runs(array $dates): array
    {
        $runs = [];

        foreach ($dates as $date) {
            $last = array_key_last($runs);

            if ($last !== null && $runs[$last][array_key_last($runs[$last])]->addDay()->equalTo($date)) {
                $runs[$last][] = $date;

                continue;
            }

            $runs[] = [$date];
        }

        return $runs;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function addedNights(CarbonImmutable $newArrival, CarbonImmutable $newDeparture, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): array
    {
        $added = [];

        for ($night = $newArrival; $night->lt($newDeparture); $night = $night->addDay()) {
            if ($night->lt($oldArrival) || $night->gte($oldDeparture)) {
                $added[] = $night;
            }
        }

        return $added;
    }
}
