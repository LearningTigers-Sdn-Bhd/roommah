<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilitySessionLength;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddFacilitySessions
{
    /** @param array{starts_at: string, ends_at: string} $times */
    public function __invoke(User $actor, Facility $facility, array $times, FacilitySessionLength $length): int
    {
        $from = $this->minutes($times['starts_at']);
        $to = $this->minutes($times['ends_at']);
        $step = $length->minutes() ?? ($to - $from);

        if ($step <= 0 || $from + $step > $to) {
            throw ValidationException::withMessages(['length' => __('A session this long does not fit between From and To.')]);
        }

        return DB::transaction(function () use ($actor, $facility, $times, $from, $to, $step): int {
            $facility = Facility::query()->where('property_id', $facility->property_id)->lockForUpdate()->findOrFail($facility->id);
            $existing = [];
            foreach ($facility->sessions()->where('property_id', $facility->property_id)
                ->whereBetween('starts_at', [$times['starts_at'], $times['ends_at']])->get(['starts_at', 'ends_at']) as $session) {
                $existing[substr($session->starts_at, 0, 5).'-'.substr($session->ends_at, 0, 5)] = true;
            }

            $added = 0;
            for ($start = $from; $start + $step <= $to; $start += $step) {
                $startsAt = $this->clockTime($start);
                $endsAt = $this->clockTime($start + $step);

                if (isset($existing[$startsAt.'-'.$endsAt])) {
                    continue;
                }

                $session = new FacilitySession(['starts_at' => $startsAt, 'ends_at' => $endsAt]);
                $session->property_id = $facility->property_id;
                $facility->sessions()->save($session);

                activity()->performedOn($session)->causedBy($actor)->event('facility_session.created')
                    ->withProperties(['property_id' => $facility->property_id, 'facility_id' => $facility->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt])
                    ->tap(static function (Activity $activity) use ($facility): void {
                        $activity->property_id = $facility->property_id;
                    })->log('Facility session added');
                $added++;
            }

            if ($added === 0) {
                throw ValidationException::withMessages(['ends_at' => __('This facility already has a session at these times.')]);
            }

            return $added;
        });
    }

    private function minutes(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    private function clockTime(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
