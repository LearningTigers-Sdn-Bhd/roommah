<?php

declare(strict_types=1);

namespace App\Actions\Events;

use App\Enums\BusinessDates\DocumentType;
use App\Enums\Events\EventStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Exceptions\ActionRefused;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Events\EventPayer;
use Illuminate\Support\Facades\DB;

final class CreateEvent
{
    public function __construct(private readonly NextDocumentNumber $numbers, private readonly EventPayer $payer) {}

    /**
     * An event and its one Open event folio, numbered and paid by the same payer, in one transaction.
     *
     * @param  array{name: string, payer_guest_id: ?int, payer_company_id: ?int, starts_on: string, ends_on: string, status: EventStatus, notes?: ?string}  $attributes
     */
    public function __invoke(User $actor, Property $property, array $attributes): Event
    {
        if (! in_array($attributes['status'], [EventStatus::Tentative, EventStatus::Confirmed], true)) {
            throw ActionRefused::because(__('A new event is Tentative or Confirmed.'), 'event_status_invalid');
        }
        if ($attributes['ends_on'] < $attributes['starts_on']) {
            throw ActionRefused::because(__('The last day cannot be before the first day.'), 'event_dates_invalid');
        }

        return DB::transaction(function () use ($actor, $property, $attributes): Event {
            $this->payer->assertValid($property->id, $attributes['payer_guest_id'], $attributes['payer_company_id']);

            $event = new Event([
                'number' => ($this->numbers)($property, DocumentType::Event)->reference,
                'name' => $attributes['name'],
                'payer_guest_id' => $attributes['payer_guest_id'],
                'payer_company_id' => $attributes['payer_company_id'],
                'starts_on' => $attributes['starts_on'],
                'ends_on' => $attributes['ends_on'],
                'status' => $attributes['status'],
                'notes' => $attributes['notes'] ?? null,
            ]);
            $event->forceFill(['property_id' => $property->id])->save();

            $folio = new Folio([
                'event_id' => $event->id,
                'number' => ($this->numbers)($property, DocumentType::Folio)->reference,
                'type' => FolioType::Event,
                'status' => FolioStatus::Open,
                'payer_guest_id' => $event->payer_guest_id,
                'payer_company_id' => $event->payer_company_id,
            ]);
            $folio->forceFill(['property_id' => $property->id])->save();

            activity()->performedOn($event)->causedBy($actor)->event('events.created')
                ->withProperties(['number' => $event->number, 'folio_id' => $folio->id])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('Event created');

            return $event;
        }, 3);
    }
}
