<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRun;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;

final class VanJob
{
    public function __construct(private readonly PropertyBusinessDate $businessDate) {}

    public static function ensureScoped(Property $property, TransportRun $run): void
    {
        abort_unless($run->property_id === $property->id && $run->mode === TransportMode::Road && $run->kind === RunKind::Job, 404);
    }

    public function lock(Property $property, TransportRun $run): TransportRun
    {
        return TransportRun::query()->where('property_id', $property->id)
            ->where('mode', TransportMode::Road)->where('kind', RunKind::Job)
            ->lockForUpdate()->findOrFail($run->id);
    }

    public function ensureEditable(Property $property, string $date, ?TransportRun $run = null): void
    {
        if ($run?->done_at !== null) {
            throw ActionRefused::because(__('Mark the van job as not done before changing it.'), 'job_done');
        }

        if ($date < $this->businessDate->date($property)->toDateString()) {
            throw ActionRefused::because(__('Past van jobs cannot be changed. Pick the business date or a later date.'), 'date_closed');
        }
    }

    /** @param array<string, mixed> $details */
    public function log(User $actor, Property $property, TransportRun $run, string $event, string $message, array $details = []): void
    {
        activity()->performedOn($property)->causedBy($actor)->event($event)
            ->withProperties([
                'property_id' => $property->id,
                'transport_run_id' => $run->id,
                'date' => $run->date->toDateString(),
                'job_type' => $run->job_type?->value,
                ...$details,
            ])->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })->log($message);
    }
}
