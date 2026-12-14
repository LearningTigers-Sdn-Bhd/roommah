<?php

declare(strict_types=1);

use App\Actions\Events\CancelEvent;
use App\Actions\Events\CompleteEvent;
use App\Actions\Events\ConfirmEvent;
use App\Actions\Events\CreateEvent;
use App\Actions\Events\ReopenEvent;
use App\Actions\Events\UpdateEvent;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Events\EventStatus;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Tests\Support\EventsTestHelper as Events;

function newEventInput(array $overrides = []): array
{
    return [...[
        'name' => 'Wedding dinner', 'payer_guest_id' => null, 'payer_company_id' => null,
        'starts_on' => '2026-12-20', 'ends_on' => '2026-12-20', 'status' => EventStatus::Confirmed, 'notes' => null,
    ], ...$overrides];
}

function refusalCode(callable $run): string
{
    try {
        $run();
    } catch (ActionRefused $refused) {
        return $refused->errorCode;
    }

    return 'none';
}

test('an event is created with an Event number and one Open event folio paid by its payer', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $guest = Guest::factory()->create(['property_id' => $property->id]);

    $event = app(CreateEvent::class)($owner, $property, newEventInput(['payer_guest_id' => $guest->id]));
    $folio = Events::folioOf($event);

    expect($event->number)->toMatch('/^[A-Z0-9]+-269\d+$/')
        ->and($event->property_id)->toBe($property->id)
        ->and($event->status)->toBe(EventStatus::Confirmed)
        ->and($folio->type)->toBe(FolioType::Event)
        ->and($folio->status)->toBe(FolioStatus::Open)
        ->and($folio->reservation_id)->toBeNull()
        ->and($folio->payer_guest_id)->toBe($guest->id)
        ->and($folio->number)->not->toBe($event->number)
        ->and(Activity::query()->where('event', 'events.created')->where('subject_id', $event->id)->value('property_id'))->toBe($property->id);
});

test('an event payer must be one guest or one active company of the same property', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $foreign = Guest::factory()->create(['property_id' => Property::factory()->create()->id]);
    $guest = Guest::factory()->create(['property_id' => $property->id]);
    $company = Company::factory()->create(['property_id' => $property->id]);
    $create = fn (array $payer) => fn () => app(CreateEvent::class)($owner, $property, newEventInput($payer));

    expect(refusalCode($create(['payer_guest_id' => $foreign->id])))->toBe('event_payer_invalid')
        ->and(refusalCode($create([])))->toBe('event_payer_invalid')
        ->and(refusalCode($create(['payer_guest_id' => $guest->id, 'payer_company_id' => $company->id])))->toBe('event_payer_invalid')
        ->and(refusalCode($create(['payer_guest_id' => $guest->id, 'status' => EventStatus::Completed])))->toBe('event_status_invalid')
        ->and(Event::query()->count())->toBe(0)
        ->and(Folio::query()->whereNotNull('event_id')->count())->toBe(0);
});

test('the database allows one active folio per event and never a folio with two owners', function () {
    ['property' => $property] = Events::setup();
    $folio = Events::folioOf(Events::event($property));

    expect(fn () => Folio::factory()->create([
        'property_id' => $property->id, 'reservation_id' => null, 'event_id' => $folio->event_id, 'type' => FolioType::Event,
    ]))->toThrow(QueryException::class);
    expect(fn () => $folio->forceFill(['reservation_id' => Folio::factory()->create(['property_id' => $property->id])->reservation_id])->save())
        ->toThrow(QueryException::class);
});

test('changing the payer of an event moves the Open folio to the new payer', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property);
    $company = Company::factory()->create(['property_id' => $property->id]);

    app(UpdateEvent::class)($owner, $event, [
        'name' => 'Sabah Tourism meeting', 'payer_guest_id' => null, 'payer_company_id' => $company->id,
        'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21', 'notes' => 'Projector in the hall',
    ]);

    $folio = Events::folioOf($event)->refresh();
    expect($event->refresh()->ends_on->toDateString())->toBe('2026-12-21')
        ->and($event->payer_guest_id)->toBeNull()
        ->and($folio->payer_company_id)->toBe($company->id)
        ->and($folio->payer_guest_id)->toBeNull();
});

test('new event dates must keep live bookings inside, and an update with a foreign payer is refused', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property, ['starts_on' => '2026-12-20', 'ends_on' => '2026-12-22']);
    $booking = Events::booking($event, Events::hall($property), ['booking_date' => '2026-12-22']);
    $input = fn (array $o) => [...['name' => $event->name, 'payer_guest_id' => $event->payer_guest_id, 'payer_company_id' => null, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-22'], ...$o];

    expect(refusalCode(fn () => app(UpdateEvent::class)($owner, $event, $input(['ends_on' => '2026-12-21']))))->toBe('booking_outside_event')
        ->and($event->refresh()->ends_on->toDateString())->toBe('2026-12-22');

    $booking->forceFill(['status' => FacilityBookingStatus::Cancelled, 'cancelled_at' => now()])->save();
    app(UpdateEvent::class)($owner, $event, $input(['ends_on' => '2026-12-21']));
    expect($event->refresh()->ends_on->toDateString())->toBe('2026-12-21');

    $foreign = Guest::factory()->create(['property_id' => Property::factory()->create()->id]);
    expect(refusalCode(fn () => app(UpdateEvent::class)($owner, $event, $input(['payer_guest_id' => $foreign->id]))))->toBe('event_payer_invalid');
});

test('a completed or cancelled event cannot be edited', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    foreach ([Events::event($property, ['status' => EventStatus::Completed]), Events::event($property, ['status' => EventStatus::Cancelled, 'cancelled_at' => now()])] as $event) {
        expect(refusalCode(fn () => app(UpdateEvent::class)($owner, $event, [
            'name' => 'New', 'payer_guest_id' => $event->payer_guest_id, 'payer_company_id' => null, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-20',
        ])))->toBe('event_not_open');
    }
});

test('confirm and cancel follow the status rules and a refusal logs nothing', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $tentative = Events::event($property, ['status' => EventStatus::Tentative]);
    $confirmed = Events::event($property);

    app(ConfirmEvent::class)($owner, $tentative);
    expect($tentative->refresh()->status)->toBe(EventStatus::Confirmed)
        ->and(refusalCode(fn () => app(ConfirmEvent::class)($owner, $confirmed)))->toBe('event_not_tentative')
        ->and(Activity::query()->where('event', 'events.confirmed')->where('subject_id', $confirmed->id)->exists())->toBeFalse();

    app(CancelEvent::class)($owner, $confirmed);
    expect($confirmed->refresh()->status)->toBe(EventStatus::Cancelled)
        ->and($confirmed->cancelled_by)->toBe($owner->id)
        ->and($confirmed->cancelled_at)->not->toBeNull()
        ->and(refusalCode(fn () => app(CancelEvent::class)($owner, $confirmed)))->toBe('event_not_open')
        ->and(Activity::query()->where('event', 'events.cancelled')->where('subject_id', $confirmed->id)->count())->toBe(1);
});

test('confirming moves the Tentative bookings to Confirmed, and one that clashes refuses everything', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $hall = Events::hall($property);
    $other = Events::hall($property);
    $event = Events::event($property, ['status' => EventStatus::Tentative]);
    $fits = Events::booking($event, $other);
    $clash = Events::booking($event, $hall, ['starts_at' => '09:00:00', 'ends_at' => '12:00:00']);
    Events::booking(Events::event($property), $hall, ['starts_at' => '11:00:00', 'ends_at' => '13:00:00']);

    expect(refusalCode(fn () => app(ConfirmEvent::class)($owner, $event)))->toBe('facility_full')
        ->and($event->refresh()->status)->toBe(EventStatus::Tentative)
        ->and($fits->refresh()->status)->toBe(FacilityBookingStatus::Tentative)
        ->and($clash->refresh()->status)->toBe(FacilityBookingStatus::Tentative)
        ->and(Activity::query()->where('event', 'events.confirmed')->exists())->toBeFalse();

    $clash->forceFill(['starts_at' => '13:00:00', 'ends_at' => '15:00:00'])->save();
    app(ConfirmEvent::class)($owner, $event);

    expect($event->refresh()->status)->toBe(EventStatus::Confirmed)
        ->and($fits->refresh()->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($clash->refresh()->status)->toBe(FacilityBookingStatus::Confirmed);
});

test('two Tentative bookings of one event that clash with each other cannot both confirm', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $hall = Events::hall($property);
    $event = Events::event($property, ['status' => EventStatus::Tentative]);
    Events::booking($event, $hall);
    Events::booking($event, $hall, ['starts_at' => '10:00:00', 'ends_at' => '11:00:00']);

    expect(refusalCode(fn () => app(ConfirmEvent::class)($owner, $event)))->toBe('facility_full')
        ->and($event->refresh()->status)->toBe(EventStatus::Tentative)
        ->and(FacilityBooking::query()->where('status', FacilityBookingStatus::Confirmed)->count())->toBe(0);
});

test('cancelling an event cancels its live bookings and reverses a posted charge once', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property);
    $hall = Events::hall($property);
    $posted = Events::booking($event, $hall);
    $live = Events::booking($event, $hall, ['starts_at' => '13:00:00', 'ends_at' => '15:00:00']);
    $folio = Events::folioOf($event);
    $line = FolioLine::factory()->create([
        'property_id' => $property->id, 'folio_id' => $folio->id, 'idempotency_key' => 'facility:'.$posted->id,
        'amount' => '1500.00', 'unit_amount' => '1500.00', 'posting_date' => '2026-12-14', 'service_date' => '2026-12-14',
    ]);

    app(CancelEvent::class)($owner, $event);

    expect($posted->refresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and($live->refresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and(FolioLine::query()->where('folio_id', $folio->id)->sum('amount'))->toEqual('0.00')
        ->and(FolioLine::query()->where('reversal_of_id', $line->id)->count())->toBe(1)
        ->and($folio->refresh()->status)->toBe(FolioStatus::Open)
        ->and(refusalCode(fn () => app(CancelEvent::class)($owner, $event)))->toBe('event_not_open')
        ->and(FolioLine::query()->where('folio_id', $folio->id)->count())->toBe(2);
});

test('a cancellation that cannot reverse a posted charge changes nothing', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property);
    $booking = Events::booking($event, Events::hall($property));
    FolioLine::factory()->create([
        'property_id' => $property->id, 'folio_id' => Events::folioOf($event)->id, 'idempotency_key' => 'facility:'.$booking->id,
        'amount' => '1500.00', 'unit_amount' => '1500.00',
    ]);
    Events::folioOf($event)->forceFill(['status' => FolioStatus::Closed, 'closed_at' => now()])->save();

    expect(fn () => app(CancelEvent::class)($owner, $event))->toThrow(ActionRefused::class);
    expect($event->refresh()->status)->toBe(EventStatus::Confirmed)
        ->and($booking->refresh()->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and(FolioLine::query()->where('kind', TransactionKind::Charge)->count())->toBe(1);
});

test('completing an event needs it Confirmed, and reopening needs it Completed', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $event = Events::event($property);
    $tentative = Events::event($property, ['status' => EventStatus::Tentative]);
    $cancelled = Events::event($property, ['status' => EventStatus::Cancelled, 'cancelled_at' => now()]);

    app(CompleteEvent::class)($owner, $event);
    app(CompleteEvent::class)($owner, $tentative);
    app(CompleteEvent::class)($owner, $cancelled);
    app(ReopenEvent::class)($owner, $tentative);

    expect($event->refresh()->status)->toBe(EventStatus::Completed)
        ->and($tentative->refresh()->status)->toBe(EventStatus::Tentative)
        ->and($cancelled->refresh()->status)->toBe(EventStatus::Cancelled);

    app(ReopenEvent::class)($owner, $event);
    app(ReopenEvent::class)($owner, $event);

    expect($event->refresh()->status)->toBe(EventStatus::Confirmed)
        ->and(Activity::query()->where('event', 'events.completed')->where('subject_id', $event->id)->count())->toBe(1)
        ->and(Activity::query()->where('event', 'events.reopened')->where('subject_id', $event->id)->count())->toBe(1);
});

test('an event of another property is never found by an action', function () {
    ['property' => $property, 'owner' => $owner] = Events::setup();
    $foreign = Event::factory()->create();
    $mine = Events::event($property);
    $foreign->property_id = $property->id;

    expect(fn () => app(CancelEvent::class)($owner, $foreign))->toThrow(ModelNotFoundException::class);
    expect($mine->refresh()->status)->toBe(EventStatus::Confirmed)
        ->and(Facility::query()->count())->toBe(0);
});
