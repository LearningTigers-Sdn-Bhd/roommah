<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationUnitAddOnData;
use App\Data\Reservations\ReservationUnitDetailData;
use App\Data\Reservations\ReservationUnitNightData;
use App\Enums\Reservations\StayType;
use App\Models\Folio\FolioLine;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Batch-loads all unit, night, add-on, day-use, and summary data for the reservation page in fixed queries.
 */
final class ReservationOverview
{
    public function __construct(private ReservationFolioProjection $projection) {}

    /**
     * @return array{
     *     units: list<ReservationUnitDetailData>,
     *     models: Collection<int, ReservationUnit>,
     *     staySummary: array{first_arrival: string|null, last_departure: string|null, unit_count: int, room_nights: int, stay_type: string},
     *     money: array{room_total: string, charged: string, scheduled_total: string, projected_total: string, paid: string, billed: string, balance: string, projected_balance: string, projection_incomplete: bool, projection_problems: list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>},
     *     projection: ScheduledProjection,
     * }
     */
    public function build(Reservation $reservation, bool $canViewGuests): array
    {
        $units = $reservation->units()
            ->with([
                'roomType:id,name,sell_unit',
                'ratePlan:id,name',
                'childAges:id,reservation_unit_id,age',
                'nights' => static fn ($q) => $q->orderBy('date')->with(['room:id,number', 'bed:id,room_id,label', 'bed.room:id,number']),
                'addOns' => static fn ($q) => $q->orderBy('id')->with('chargeItem:id,name'),
                'dayUse.room:id,number',
                'guests' => static fn ($q) => $q->where('is_primary', true)->with('guest:id,full_name'),
            ])
            ->orderBy('id')
            ->get();

        $postedKeys = $this->postedIdempotencyKeys($reservation->property_id, $units);
        $unitDtos = [];
        $roomNights = 0;

        foreach ($units as $unit) {
            $nights = [];
            $unitTotal = BigDecimal::zero();

            foreach ($unit->nights as $night) {
                /** @var UnitNight $night */
                $unitTotal = $unitTotal->plus($night->amount);
                $nights[] = new ReservationUnitNightData(
                    id: $night->id,
                    date: $night->date->toDateString(),
                    roomId: $night->room_id,
                    roomNumber: $night->room?->number,
                    bedId: $night->bed_id,
                    bedLabel: $night->bed !== null ? ($night->bed->room->number.' · '.$night->bed->label) : null,
                    baseAmount: (string) $night->base_amount,
                    extraAmount: (string) $night->extra_amount,
                    supplementAmount: (string) $night->supplement_amount,
                    discountAmount: (string) $night->discount_amount,
                    overrideAmount: $night->override_amount !== null ? (string) $night->override_amount : null,
                    amount: (string) $night->amount,
                    isPosted: isset($postedKeys['night:'.$night->id]),
                );
            }

            $dayUseData = null;

            if ($unit->dayUse !== null) {
                $unitTotal = $unitTotal->plus($unit->dayUse->amount);
                $dayUseData = [
                    'room_id' => $unit->dayUse->room_id,
                    'room_number' => $unit->dayUse->room?->number,
                    'date' => $unit->dayUse->date->toDateString(),
                    'starts_at' => substr($unit->dayUse->starts_at, 0, 5),
                    'ends_at' => substr($unit->dayUse->ends_at, 0, 5),
                    'hours' => $unit->dayUse->hours,
                    'amount' => (string) $unit->dayUse->amount,
                ];
            }

            if ($unit->status->holdsInventory()) {
                $roomNights += count($nights);
            }

            $addOns = [];

            foreach ($unit->addOns as $addOn) {
                /** @var UnitAddOn $addOn */
                $lineTotal = BigDecimal::of((string) $addOn->unit_amount)->multipliedBy($addOn->quantity)->toScale(2)->__toString();
                $addOns[] = new ReservationUnitAddOnData(
                    id: $addOn->id,
                    chargeItemId: $addOn->charge_item_id,
                    chargeItemName: $addOn->chargeItem->name,
                    serviceDate: $addOn->service_date?->toDateString(),
                    quantity: $addOn->quantity,
                    unitAmount: (string) $addOn->unit_amount,
                    lineTotal: $lineTotal,
                    isPosted: isset($postedKeys['addon:'.$addOn->id]),
                );
            }

            $firstNight = $nights[0] ?? null;
            $assignedLabel = $dayUseData !== null
                ? $dayUseData['room_number']
                : ($firstNight !== null ? ($firstNight->bedLabel ?? $firstNight->roomNumber) : null);

            $primaryGuest = $canViewGuests ? $unit->guests->first()?->guest?->full_name : null;

            $unitDtos[] = new ReservationUnitDetailData(
                id: $unit->id,
                roomTypeId: $unit->room_type_id,
                roomTypeName: $unit->roomType->name,
                sellUnit: $unit->roomType->sell_unit->value,
                ratePlanId: $unit->rate_plan_id,
                ratePlanName: $unit->ratePlan->name,
                arrivalDate: $unit->arrival_date->toDateString(),
                departureDate: $unit->departure_date->toDateString(),
                arrivalTime: substr($unit->arrival_time, 0, 5),
                departureTime: substr($unit->departure_time, 0, 5),
                stayType: $unit->stay_type->value,
                adults: $unit->adults,
                children: $unit->children,
                childAges: array_values($unit->childAges->pluck('age')->map(static fn (mixed $a): int => (int) $a)->all()),
                status: $unit->status->value,
                assignedLabel: $assignedLabel,
                primaryGuestName: $primaryGuest,
                unitTotal: $unitTotal->toScale(2)->__toString(),
                nights: $nights,
                addOns: $addOns,
                dayUse: $dayUseData,
            );
        }

        $live = $units->filter(static fn (ReservationUnit $u): bool => $u->status->holdsInventory());
        $dated = $live->isEmpty() ? $units : $live;
        $firstDated = $dated->first();

        $reservation->loadMissing('property.settings');
        $projected = $this->projection->forReservation($reservation->property, $reservation);

        return [
            'units' => $unitDtos,
            'models' => $units,
            'staySummary' => [
                'first_arrival' => $dated->min(static fn (ReservationUnit $u): string => $u->arrival_date->toDateString()),
                'last_departure' => $dated->max(static fn (ReservationUnit $u): string => $u->departure_date->toDateString()),
                'unit_count' => $live->isEmpty() ? $units->count() : $live->count(),
                'room_nights' => $roomNights,
                'stay_type' => $firstDated !== null ? $firstDated->stay_type->value : StayType::Overnight->value,
            ],
            'money' => $projected['money'],
            'projection' => $projected['projection'],
        ];
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @return array<string, true>
     */
    private function postedIdempotencyKeys(int $propertyId, Collection $units): array
    {
        $keys = [];

        foreach ($units as $unit) {
            foreach ($unit->nights as $night) {
                $keys[] = 'night:'.$night->id;
            }

            foreach ($unit->addOns as $addOn) {
                $keys[] = 'addon:'.$addOn->id;
            }
        }

        if ($keys === []) {
            return [];
        }

        return array_fill_keys(
            FolioLine::query()
                ->where('property_id', $propertyId)
                ->whereIn('idempotency_key', $keys)
                ->pluck('idempotency_key')
                ->all(),
            true,
        );
    }
}
