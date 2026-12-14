<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Actions\Facilities\CancelFacilityBooking;
use App\Enums\Events\EventStatus;
use App\Exceptions\ActionRefused;
use App\Models\Events\Event;
use App\Models\Facilities\FacilityBooking;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CancelEvent
{
    public function __construct(private readonly CancelFacilityBooking $cancelBooking) {}

    /**
     * Cancel a Tentative or Confirmed event and every live booking of it, which reverses posted charges once.
     * The folio stays Open: staff refund the deposit or post a fee, then close it. A booking whose charge cannot be
     * reversed refuses the whole cancellation.
     */
    public function __invoke(?User $actor, Event $event): Event
    {
        return DB::transaction(function () use ($actor, $event): Event {
            $current = Event::query()->where('property_id', $event->property_id)->lockForUpdate()->findOrFail($event->id);

            if (! $current->status->canTransitionTo(EventStatus::Cancelled)) {
                throw ActionRefused::because(__('This event is already completed or cancelled.'), 'event_not_open');
            }

            $current->forceFill(['status' => EventStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $actor?->id])->save();

            FacilityBooking::query()->where('property_id', $current->property_id)->where('event_id', $current->id)->live()->orderBy('id')->get()
                ->each(fn (FacilityBooking $booking) => ($this->cancelBooking)($actor, $booking));

            activity()->performedOn($current)->causedBy($actor)->event('events.cancelled')
                ->tap(static function (Activity $activity) use ($current): void {
                    $activity->property_id = $current->property_id;
                })->log('Event cancelled');

            return $current;
        }, 3);
    }
}
