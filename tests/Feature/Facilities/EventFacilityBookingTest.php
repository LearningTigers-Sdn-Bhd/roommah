<?php

declare(strict_types=1);

use App\Actions\Facilities\CancelFacilityBooking;
use App\Actions\Facilities\PostFacilityBooking;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\FolioLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function eventWorld(string $state = 'confirmed'): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-12-14', autoAssign: false);
    Feature::for($ctx['property'])->activate(Facilities::class);
    $event = Event::factory()->{$state}()->create(['property_id' => $ctx['property']->id, 'starts_on' => '2026-12-15', 'ends_on' => '2026-12-16']);
    $hall = Facility::factory()->for($ctx['property'])->create();

    return [...$ctx, 'event' => $event, 'hall' => $hall, 'staff' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager),
        'url' => "/p/{$ctx['property']->code}/events/{$event->id}/facility-bookings"];
}

function eventBookingInput(Facility $hall, array $overrides = []): array
{
    return [...['facility_id' => $hall->id, 'booking_date' => '2026-12-15', 'starts_at' => '09:00', 'ends_at' => '12:00', 'quantity' => 1], ...$overrides];
}

test('a confirmed event books a facility on its own folio and a clash is refused with nothing written', function () {
    $w = eventWorld();

    $this->actingAs($w['staff'])->post($w['url'], eventBookingInput($w['hall']))->assertSessionHasNoErrors();
    $booking = FacilityBooking::query()->sole();
    expect($booking->event_id)->toBe($w['event']->id)->and($booking->reservation_id)->toBeNull()
        ->and($booking->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($booking->folio->event_id)->toBe($w['event']->id);

    $this->postJson($w['url'], eventBookingInput($w['hall'], ['starts_at' => '11:00', 'ends_at' => '13:00']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'facility_full');
    expect(FacilityBooking::query()->count())->toBe(1);
});

test('a tentative event holds a facility without blocking anyone else', function () {
    $w = eventWorld('tentative');

    $this->actingAs($w['staff'])->post($w['url'], eventBookingInput($w['hall']))->assertSessionHasNoErrors();
    $this->post($w['url'], eventBookingInput($w['hall']))->assertSessionHasNoErrors();

    expect(FacilityBooking::query()->where('status', FacilityBookingStatus::Tentative)->count())->toBe(2);
});

test('an event booking outside the event dates or on a cancelled event is refused', function () {
    $w = eventWorld();
    $this->actingAs($w['staff'])->postJson($w['url'], eventBookingInput($w['hall'], ['booking_date' => '2026-12-20']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'booking_outside_event');

    $cancelled = eventWorld('cancelled');
    $this->actingAs($cancelled['staff'])->postJson($cancelled['url'], eventBookingInput($cancelled['hall']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'event_closed');
    expect(FacilityBooking::query()->count())->toBe(0);
});

test('an event booking posts to the event folio once and cancelling reverses it once', function () {
    $w = eventWorld();
    $booking = FacilityBooking::factory()->create(['property_id' => $w['property']->id, 'reservation_id' => null, 'event_id' => $w['event']->id,
        'facility_id' => $w['hall']->id, 'folio_id' => $w['event']->folio->id]);

    $first = app(PostFacilityBooking::class)($w['staff'], $booking);
    $second = app(PostFacilityBooking::class)($w['staff'], $booking);
    expect($second->id)->toBe($first->id)->and($first->folio_id)->toBe($w['event']->folio->id);

    app(CancelFacilityBooking::class)($w['staff'], $booking);
    app(CancelFacilityBooking::class)($w['staff'], $booking);
    expect(FolioLine::query()->where('folio_id', $first->folio_id)->count())->toBe(2)
        ->and($booking->refresh()->status)->toBe(FacilityBookingStatus::Cancelled);
});

test('event booking routes answer 404 with the flag off or for another property and 403 without events.manage', function () {
    $w = eventWorld();
    $viewer = PropertyTestHelper::addStaff($w['property'], DefaultRoleEnum::Housekeeping);
    $this->actingAs($viewer)->post($w['url'], eventBookingInput($w['hall']))->assertForbidden();

    $other = eventWorld();
    $this->actingAs($other['staff'])->postJson("/p/{$other['property']->code}/events/{$w['event']->id}/facility-bookings", eventBookingInput($other['hall']))->assertNotFound();

    Feature::for($w['property'])->deactivate(Facilities::class);
    $this->actingAs($w['staff'])->post($w['url'], eventBookingInput($w['hall']))->assertNotFound();
});
