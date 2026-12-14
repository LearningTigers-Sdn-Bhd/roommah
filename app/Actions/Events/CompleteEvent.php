<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Enums\Events\EventStatus;
use App\Models\Events\Event;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The folio close path calls this inside its transaction. Only a Confirmed event completes; any other status stays. */
final class CompleteEvent
{
    public function __invoke(?User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $current = Event::query()->where('property_id', $event->property_id)->lockForUpdate()->findOrFail($event->id);

            if ($current->status !== EventStatus::Confirmed) {
                return;
            }

            $current->forceFill(['status' => EventStatus::Completed])->save();

            activity()->performedOn($current)->causedBy($actor)->event('events.completed')
                ->tap(static function (Activity $activity) use ($current): void {
                    $activity->property_id = $current->property_id;
                })->log('Event completed');
        });
    }
}
