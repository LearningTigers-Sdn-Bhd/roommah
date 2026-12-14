<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use App\Models\Transportation\UnitTransportLeg;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Support\Facades\DB;

final class SaveIndependentBoatRun
{
    public function __construct(private readonly CurrentBusinessDate $businessDate, private readonly PropertyToday $today) {}

    /** @param array<string, mixed> $input */
    public function __invoke(User $actor, Property $property, array $input, ?int $id = null): TransportRun
    {
        return DB::transaction(function () use ($actor, $property, $input, $id): TransportRun {
            $run = $id === null ? new TransportRun : TransportRun::query()->where('property_id', $property->id)
                ->where('mode', TransportMode::Boat)->whereNull('transport_departure_id')->lockForUpdate()->findOrFail($id);
            $date = (string) $input['date'];
            $floor = ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();
            if ($date < $floor || ($run->exists && $run->date->toDateString() < $floor)) {
                throw ActionRefused::because(__('Past trips cannot be edited. Pick the business date or a later date.'), 'sailing_past');
            }
            $hasGuests = $run->exists && UnitTransportLeg::query()->where('property_id', $property->id)->where('transport_run_id', $run->id)->exists();
            if ($hasGuests) {
                throw ActionRefused::because(__('Move the guests before editing this extra trip.'), 'sailing_has_guests');
            }
            $kind = RunKind::from($input['kind']);
            $crew = array_values($input['crew'] ?? []);
            $run->forceFill([
                'property_id' => $property->id, 'mode' => TransportMode::Boat, 'date' => $date,
                'kind' => $kind, 'direction' => $kind === RunKind::Guests ? $input['direction'] : null,
                'leaves_at' => $input['leaves_at'], 'arrives_at' => $kind === RunKind::Guests ? $input['arrives_at'] : null,
                'vehicle_id' => $input['vehicle_id'] ?? null, 'pickup_point' => $input['pickup_point'] ?? null,
                'job_type' => $kind === RunKind::Job ? $input['job_type'] : null, 'note' => $input['note'] ?? null,
            ]);
            $done = $kind === RunKind::Job && (bool) ($input['done'] ?? false);
            $run->done_at = $done ? ($run->done_at ?? now()) : null;
            $run->done_by = $done ? ($run->done_by ?? $actor->id) : null;
            $run->save();
            $run->crew()->newPivotQuery()->where('in_charge', true)->update(['in_charge' => false]);
            $run->crew()->sync(array_combine($crew, array_map(fn (int $i): array => ['property_id' => $property->id, 'in_charge' => $i === 0], array_keys($crew))));

            return $run;
        });
    }
}
