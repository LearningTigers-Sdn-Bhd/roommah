<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\UnitTransportLeg;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Transportation\BoatSeats;
use Illuminate\Support\Facades\DB;

final class SaveBoatDeparture
{
    public function __construct(
        private readonly CurrentBusinessDate $businessDate,
        private readonly PropertyToday $today,
        private readonly BoatSeats $seats,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function __invoke(TransportRoute $route, array $attributes, ?TransportDeparture $departure = null): TransportDeparture
    {
        return DB::transaction(function () use ($route, $attributes, $departure): TransportDeparture {
            $route = TransportRoute::query()->where('property_id', $route->property_id)
                ->where('mode', TransportMode::Boat)->lockForUpdate()->findOrFail($route->id);
            $crew = array_values($attributes['crew'] ?? []);
            unset($attributes['crew']);
            $direction = TransportDirection::from($attributes['direction']);
            $row = $departure === null ? new TransportDeparture : TransportDeparture::query()
                ->where('property_id', $route->property_id)->where('transport_route_id', $route->id)
                ->lockForUpdate()->findOrFail($departure->id);

            $taken = TransportDeparture::query()->where('property_id', $route->property_id)->where('transport_route_id', $route->id)
                ->where('direction', $direction)->where('leaves_at', $attributes['leaves_at'])
                ->when($row->exists, fn ($query) => $query->whereKeyNot($row->id))->exists();
            if ($taken) {
                throw ActionRefused::because(__('A departure already leaves at that time. Pick another time.'), 'departure_time_taken');
            }
            if ($row->exists && $row->direction !== $direction && UnitTransportLeg::query()
                ->where('property_id', $row->property_id)->where('transport_departure_id', $row->id)->exists()) {
                throw ActionRefused::because(__('Move the booked legs before changing the direction.'), 'departure_in_use');
            }

            $row->forceFill([...$attributes, 'property_id' => $route->property_id, 'transport_route_id' => $route->id])->save();
            $row->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
            $row->crew()->sync(array_combine($crew, array_map(fn (int $index): array => ['property_id' => $route->property_id, 'in_charge' => $index === 0], array_keys($crew))));
            $this->updateGuestTimes($row, $route);

            return $row;
        }, 3);
    }

    private function updateGuestTimes(TransportDeparture $departure, TransportRoute $route): void
    {
        if (! $departure->wasChanged(['leaves_at', 'arrives_at'])) {
            return;
        }

        $property = $route->property;
        $floor = ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();
        $in = $departure->direction === TransportDirection::In;
        $timeField = $in ? 'arrives_at' : 'leaves_at';
        $this->seats->guestsFrom($departure, $floor, $timeField)
            ->when($in, fn ($query) => $query->where('status', 'confirmed'))
            ->update([$in ? 'arrival_time' : 'departure_time' => $departure->{$timeField}]);
    }
}
