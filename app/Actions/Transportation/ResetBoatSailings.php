<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportDirection;
use App\Exceptions\ActionRefused;
use App\Models\Transportation\TransportDeparture;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Transportation\BoatSeats;
use Illuminate\Support\Facades\DB;

final class ResetBoatSailings
{
    public function __construct(private readonly BoatSeats $seats, private readonly PropertyBusinessDate $businessDate) {}

    public function __invoke(TransportDeparture $departure, string $date, ?int $runId = null): void
    {
        DB::transaction(function () use ($departure, $date, $runId): void {
            $departure = TransportDeparture::query()->where('property_id', $departure->property_id)
                ->with(['route.defaultVehicle', 'defaultVehicle', 'property'])->lockForUpdate()->findOrFail($departure->id);
            if ($date < $this->businessDate->date($departure->property)->toDateString()) {
                throw ActionRefused::because(__('Past sailings cannot be reset. Pick the business date or a later date.'), 'sailing_past');
            }
            $runs = $this->seats->sailings($departure, $date)->get();
            $main = $runs->first();
            if ($runId !== null && ($main === null || $main->id === $runId || ! $runs->contains('id', $runId))) {
                throw ActionRefused::because(__('Pick an additional sailing to remove, or reset the whole date.'), 'sailing_not_found', 404);
            }
            if ($main === null) {
                return;
            }
            $removed = $runId === null ? $runs : $runs->where('id', $runId);
            foreach ($removed as $run) {
                if ($run->id !== $main->id && $this->seats->used($departure, $date, $run->id, false) > 0) {
                    throw ActionRefused::because(__('Move the guests off the additional sailing before removing it.'), 'sailing_has_guests');
                }
            }
            if ($runId === null) {
                $this->resetMain($departure, $date, $main->id);
            }
            foreach ($removed as $run) {
                $run->delete();
            }
        }, 3);
    }

    private function resetMain(TransportDeparture $departure, string $date, int $id): void
    {
        $limit = $this->seats->limit($departure, null);
        if ($limit !== null && $this->seats->used($departure, $date, $id, true) > $limit) {
            throw ActionRefused::because(__('The timetable boat has too few seats. Move guests before resetting.'), 'boat_seats_full');
        }
        $in = $departure->direction === TransportDirection::In;
        $this->seats->guests($departure, $date, $id)
            ->whereIn('status', $in ? [UnitStatus::Confirmed] : [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->update([$in ? 'arrival_time' : 'departure_time' => $in ? $departure->arrives_at : $departure->leaves_at]);
    }
}
