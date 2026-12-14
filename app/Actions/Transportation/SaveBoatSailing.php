<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRun;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Transportation\BoatSeats;
use Illuminate\Support\Facades\DB;

final class SaveBoatSailing
{
    public function __construct(
        private readonly BoatSeats $seats,
        private readonly CurrentBusinessDate $businessDate,
        private readonly PropertyToday $today,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function __invoke(TransportDeparture $departure, string $date, array $attributes, ?int $runId = null): TransportRun
    {
        return DB::transaction(function () use ($departure, $date, $attributes, $runId): TransportRun {
            $departure = TransportDeparture::query()->where('property_id', $departure->property_id)
                ->with(['route.defaultVehicle', 'defaultVehicle', 'crew'])->lockForUpdate()->findOrFail($departure->id);
            $floor = ($this->businessDate->date($departure->route->property) ?? $this->today->date($departure->route->property))->toDateString();
            if ($date < $floor) {
                throw ActionRefused::because(__('Past sailings cannot be changed. Pick the business date or a later date.'), 'sailing_past');
            }

            $main = $this->seats->sailings($departure, $date)->first() ?? $this->storeMain($departure, $date);
            $additional = (bool) ($attributes['additional'] ?? false);
            if ($additional && ($runId !== null || ! isset($attributes['vehicle_id']) || ! empty($attributes['cancelled']))) {
                throw ActionRefused::because(__('Pick a vehicle to add a new sailing.'), 'additional_sailing_invalid');
            }
            $run = $additional ? $this->newRun($departure, $date) : ($runId === null ? $main : $this->seats->sailings($departure, $date)->findOrFail($runId));
            $this->apply($departure, $run, $main, $date, $attributes);

            return $run;
        }, 3);
    }

    /** @param array<string, mixed> $attributes */
    private function apply(TransportDeparture $departure, TransportRun $run, TransportRun $main, string $date, array $attributes): void
    {
        $run->forceFill(array_intersect_key($attributes, array_flip(['leaves_at', 'arrives_at', 'pickup_point', 'vehicle_id', 'note'])));
        [$leaves, $arrives] = [$run->leaves_at ?? $departure->leaves_at, $run->arrives_at ?? $departure->arrives_at];
        if (substr($leaves, 0, 5) >= substr($arrives, 0, 5)) {
            throw ActionRefused::because(__('Arrival must be after departure.'), 'sailing_times_invalid');
        }

        $cancel = (bool) ($attributes['cancelled'] ?? ($run->cancelled_at !== null));
        $isMain = $run->id === $main->id;
        $used = $run->exists ? $this->seats->used($departure, $date, $run->id, $isMain) : 0;
        if ($cancel && $used > 0) {
            throw ActionRefused::because(__('Move the guests to another sailing before cancelling.'), 'sailing_has_guests');
        }
        $run->setRelation('vehicle', $run->vehicle()->first());
        $limit = $this->seats->limit($departure, $run);
        if (! $cancel && $limit !== null && $used > $limit) {
            throw ActionRefused::because(__('This vehicle has too few seats. Pick a bigger boat or move guests first.'), 'boat_seats_full');
        }

        $run->cancelled_at = $cancel ? ($run->cancelled_at ?? now()) : null;
        $run->save();
        if (array_key_exists('crew', $attributes)) {
            $this->syncCrew($run, array_values($attributes['crew']));
        }

        if (! $cancel && $run->wasChanged(['leaves_at', 'arrives_at'])) {
            $in = $departure->direction === TransportDirection::In;
            $this->seats->guests($departure, $date, $run->id, $isMain)
                ->whereIn('status', $in ? ['confirmed'] : ['confirmed', 'checked_in'])
                ->update([$in ? 'arrival_time' : 'departure_time' => $in ? $arrives : $leaves]);
        }
    }

    private function storeMain(TransportDeparture $departure, string $date): TransportRun
    {
        $run = $this->newRun($departure, $date);
        $run->vehicle_id = $departure->default_vehicle_id ?? $departure->route->default_vehicle_id;
        $run->save();
        $this->syncCrew($run, array_values($departure->crew->map(fn ($member): int => $member->id)->all()));

        return $run;
    }

    private function newRun(TransportDeparture $departure, string $date): TransportRun
    {
        return (new TransportRun)->forceFill([
            'property_id' => $departure->property_id, 'mode' => TransportMode::Boat, 'kind' => RunKind::Guests,
            'transport_departure_id' => $departure->id, 'direction' => $departure->direction, 'date' => $date,
        ]);
    }

    /** @param list<int> $crew */
    private function syncCrew(TransportRun $run, array $crew): void
    {
        $pivot = [];
        foreach ($crew as $index => $id) {
            $pivot[$id] = ['property_id' => $run->property_id, 'in_charge' => $index === 0];
        }
        $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
        $run->crew()->sync($pivot);
    }
}
