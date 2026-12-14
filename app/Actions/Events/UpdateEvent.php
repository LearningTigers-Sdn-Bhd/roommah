<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Exceptions\ActionRefused;
use App\Models\Events\Event;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Events\EventPayer;
use Illuminate\Support\Facades\DB;

final class UpdateEvent
{
    public function __construct(private readonly EventPayer $payer) {}

    /**
     * Name, payer, dates and notes of a Tentative or Confirmed event. New dates must keep every live facility booking
     * inside them. A new payer also becomes the payer of the Open event folio.
     *
     * @param  array{name: string, payer_guest_id: ?int, payer_company_id: ?int, starts_on: string, ends_on: string, notes?: ?string}  $attributes
     */
    public function __invoke(User $actor, Event $event, array $attributes): Event
    {
        if ($attributes['ends_on'] < $attributes['starts_on']) {
            throw ActionRefused::because(__('The last day cannot be before the first day.'), 'event_dates_invalid');
        }

        return DB::transaction(function () use ($actor, $event, $attributes): Event {
            $current = Event::query()->where('property_id', $event->property_id)->lockForUpdate()->findOrFail($event->id);

            if (! in_array($current->status, [EventStatus::Tentative, EventStatus::Confirmed], true)) {
                throw ActionRefused::because(__('A completed or cancelled event cannot be edited.'), 'event_not_open');
            }

            $this->payer->assertValid($current->property_id, $attributes['payer_guest_id'], $attributes['payer_company_id']);

            $outside = FacilityBooking::query()
                ->where('property_id', $current->property_id)->where('event_id', $current->id)->live()
                ->where(fn ($query) => $query->where('booking_date', '<', $attributes['starts_on'])->orWhere('booking_date', '>', $attributes['ends_on']))
                ->exists();

            if ($outside) {
                throw ActionRefused::because(__('A facility booking is outside these dates. Move or cancel it first.'), 'booking_outside_event');
            }

            $current->fill([
                'name' => $attributes['name'],
                'payer_guest_id' => $attributes['payer_guest_id'],
                'payer_company_id' => $attributes['payer_company_id'],
                'starts_on' => $attributes['starts_on'],
                'ends_on' => $attributes['ends_on'],
                'notes' => $attributes['notes'] ?? null,
            ]);
            $changes = array_keys($current->getDirty());
            $current->save();

            if (array_intersect(['payer_guest_id', 'payer_company_id'], $changes) !== []) {
                Folio::query()->where('property_id', $current->property_id)->where('event_id', $current->id)->where('status', FolioStatus::Open)
                    ->update(['payer_guest_id' => $current->payer_guest_id, 'payer_company_id' => $current->payer_company_id]);
            }

            activity()->performedOn($current)->causedBy($actor)->event('events.updated')
                ->withProperties(['changed' => $changes])
                ->tap(static function (Activity $activity) use ($current): void {
                    $activity->property_id = $current->property_id;
                })->log('Event updated');

            return $current;
        }, 3);
    }
}
