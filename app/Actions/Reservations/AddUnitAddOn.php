<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Data\Reservations\NewAddOnData;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Catalogues\ChargeChildPrices;
use App\Services\Catalogues\ChargeQuantityResolver;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Schedules one charge item as add-on rows on an open reservation unit.
 */
final class AddUnitAddOn
{
    public function __construct(
        private ChargeQuantityResolver $quantityResolver,
        private ChargeChildPrices $childPrices,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    public function __invoke(?User $actor, ReservationUnit $unit, NewAddOnData $data): AddOnResult
    {
        return DB::transaction(function () use ($actor, $unit, $data): AddOnResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return AddOnResult::refused(AddOnResult::REFUSAL_UNIT_NOT_OPEN);
            }

            $item = ChargeItem::query()
                ->where('property_id', $locked->property_id)
                ->active()
                ->find($data->chargeItemId);

            if ($item === null) {
                return AddOnResult::refused(AddOnResult::REFUSAL_CHARGE_ITEM_NOT_FOUND);
            }

            $isNightly = in_array($item->charging_unit, [ChargingUnit::PerNight, ChargingUnit::PerGuestNight], true);

            if ($locked->stay_type === StayType::DayUse && $isNightly) {
                return AddOnResult::refused(AddOnResult::REFUSAL_NIGHTLY_ITEM_FOR_DAY_USE);
            }

            if ($item->charging_unit === ChargingUnit::PerItem && $data->quantity !== null && ($data->quantity < 1 || $data->quantity > 999)) {
                return AddOnResult::refused(AddOnResult::REFUSAL_QUANTITY_INVALID);
            }

            $property = $locked->property;
            $businessDate = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

            if (! $isNightly && $data->serviceDate !== null) {
                $serviceDate = $data->serviceDate->startOfDay();
                $arrival = $locked->arrival_date->toImmutable()->startOfDay();
                $lastDay = $locked->stay_type === StayType::DayUse
                    ? $arrival
                    : $locked->departure_date->toImmutable()->startOfDay()->subDay();

                if ($serviceDate->lt($arrival) || $serviceDate->gt($lastDay)) {
                    return AddOnResult::refused(AddOnResult::REFUSAL_SERVICE_DATE_OUTSIDE_STAY);
                }

                if ($serviceDate->lt($businessDate)) {
                    return AddOnResult::refused(AddOnResult::REFUSAL_SERVICE_DATE_IN_PAST);
                }
            }

            $amountInput = $data->unitAmount ?? $item->default_amount;

            if ($amountInput === null || preg_match('/^\d+(\.\d{1,2})?$/', (string) $amountInput) !== 1) {
                return AddOnResult::refused(AddOnResult::REFUSAL_AMOUNT_INVALID);
            }

            $currency = $property->settings->currency;
            $adultAmount = Money::of((string) $amountInput, $currency, roundingMode: RoundingMode::Down);
            $defaultAmount = $item->default_amount === null ? null : Money::of($item->default_amount, $currency);

            if ($data->unitAmount !== null && ! $item->allow_override && ($defaultAmount === null || ! $adultAmount->isEqualTo($defaultAmount))) {
                return AddOnResult::refused(AddOnResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED);
            }

            /** @var list<int> $childAges */
            $childAges = $locked->childAges()->pluck('age')->map(static fn (mixed $age): int => (int) $age)->all();
            $split = $this->childPrices->split($item, $childAges, $locked->children);
            $rows = $this->quantityResolver->rows(
                $item->charging_unit,
                $locked->arrival_date->toImmutable(),
                $locked->departure_date->toImmutable(),
                $locked->adults,
                $locked->children,
                $businessDate,
                $data->quantity,
                $data->serviceDate,
                $split,
            );

            if ($rows === []) {
                return AddOnResult::refused(AddOnResult::REFUSAL_SERVICE_DATE_IN_PAST);
            }

            $created = [];

            foreach ($rows as $row) {
                $rowAmount = $this->childPrices->rowAmount($row['child_price'], $adultAmount, $defaultAmount);

                /** @var UnitAddOn $addOn */
                $addOn = $locked->addOns()->create([
                    'charge_item_id' => $item->id,
                    'service_date' => $row['service_date']?->toDateString(),
                    'quantity' => $row['quantity'],
                    'unit_amount' => (string) $rowAmount->getAmount(),
                    'property_age_group_id' => $row['age_group_id'],
                ]);
                $created[] = $addOn;
            }

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.add_on_added')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'charge_item_id' => $item->id,
                    'rows' => count($created),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Add-on scheduled for unit');

            return AddOnResult::added($created);
        });
    }
}
