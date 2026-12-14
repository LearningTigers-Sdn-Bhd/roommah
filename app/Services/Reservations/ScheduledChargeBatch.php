<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

final class ScheduledChargeBatch
{
    /**
     * @param  list<int>  $ids
     * @return array{units: array<int, array<int, ReservationUnit>>, rules: array<int, array<int, FolioRoutingRule>>, folios: array<int, array<int, Folio>>, posted: array<string, true>}
     */
    public function load(Property $property, array $ids): array
    {
        $units = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereIn('reservation_id', $ids)
            ->whereIn('status', array_map(static fn (UnitStatus $s): string => $s->value, UnitStatus::holdingInventory()))
            ->with([
                'roomType:id,name,sell_unit',
                'discount',
                'taxWaivers:id,reservation_unit_id,tax_id',
                'nights' => static fn ($q) => $q->orderBy('date')->with('ratePlan:id,name'),
                'addOns' => static fn ($q) => $q->whereNull('folio_line_id')->orderBy('id')->with('chargeItem.transactionCode'),
                'dayUse',
                'guests' => static fn ($q) => $q->where('is_primary', true)->with('guest:id,nationality_code'),
            ])
            ->orderBy('id')
            ->get();

        $rules = FolioRoutingRule::query()
            ->whereIn('reservation_id', $ids)
            ->whereHas('reservation', static fn ($query) => $query->where('property_id', $property->id))
            ->get();

        $folios = Folio::query()
            ->where('property_id', $property->id)
            ->whereIn('reservation_id', $ids)
            ->where('status', '!=', FolioStatus::Voided->value)
            ->with('payerCompany:id,pays_collected_taxes')
            ->orderBy('id')
            ->get();

        return [
            'units' => $units->groupBy('reservation_id')->map->all()->all(),
            'rules' => $rules->groupBy('reservation_id')->map->all()->all(),
            'folios' => $folios->groupBy('reservation_id')->map->all()->all(),
            'posted' => $this->postedKeys($property->id, $units),
        ];
    }

    /**
     * @param  EloquentCollection<int, ReservationUnit>  $units
     * @return array<string, true>
     */
    private function postedKeys(int $propertyId, EloquentCollection $units): array
    {
        $keys = [];
        $nightIds = [];
        $addOnIds = [];

        foreach ($units as $unit) {
            if ($unit->stay_type === StayType::DayUse) {
                $keys[] = 'dayuse:'.$unit->id;
            }

            foreach ($unit->nights as $night) {
                $keys[] = 'night:'.$night->id;
                $nightIds[] = $night->id;
            }

            foreach ($unit->addOns as $addOn) {
                $keys[] = 'addon:'.$addOn->id;
                $addOnIds[] = $addOn->id;
            }
        }

        $found = [];

        if ($keys !== []) {
            foreach (FolioLine::query()->where('property_id', $propertyId)->whereIn('idempotency_key', $keys)->pluck('idempotency_key') as $k) {
                $found[(string) $k] = true;
            }
        }

        if ($nightIds !== []) {
            $nightMorph = (new UnitNight)->getMorphClass();

            foreach (FolioLine::query()->where('property_id', $propertyId)->where('source_type', $nightMorph)->whereIn('source_id', $nightIds)->pluck('source_id') as $id) {
                $found['night:'.(int) $id] = true;
            }
        }

        if ($addOnIds !== []) {
            $addOnMorph = (new UnitAddOn)->getMorphClass();

            foreach (FolioLine::query()->where('property_id', $propertyId)->where('source_type', $addOnMorph)->whereIn('source_id', $addOnIds)->pluck('source_id') as $id) {
                $found['addon:'.(int) $id] = true;
            }
        }

        return $found;
    }
}
