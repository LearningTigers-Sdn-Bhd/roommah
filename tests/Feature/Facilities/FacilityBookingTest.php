<?php

declare(strict_types=1);

use App\Actions\Facilities\CancelFacilityBooking;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Facilities\SaveFacilityBooking;
use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Features\Facilities;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilitySession;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\AuditRace;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function facilityStay(bool $featureOn = true): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-12-14', autoAssign: false);
    if ($featureOn) {
        Feature::for($ctx['property'])->activate(Facilities::class);
    }
    $stay = FrontDeskTestHelper::createOvernightUnit($ctx['property'], $ctx['roomType'], $ctx['ratePlan'], $ctx['source'], '2026-12-14', '2026-12-17', $ctx['room101']);

    return [...$ctx, ...$stay, 'staff' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager)];
}

function bookingInput(array $stay, Facility $facility, array $overrides = []): array
{
    return [...['reservation_id' => $stay['reservation']->id, 'facility_id' => $facility->id, 'booking_date' => '2026-12-15',
        'starts_at' => '09:00', 'ends_at' => '12:00', 'quantity' => 1], ...$overrides];
}

test('the facilities page shows live stays and fixed sessions and distinguishes day tours from included activities', function () {
    $stay = facilityStay();
    $property = $stay['property'];
    $activity = Facility::factory()->for($property)->byPerson()->create();
    FacilitySession::factory()->for($activity)->create(['starts_at' => '09:00:00', 'ends_at' => '12:00:00']);
    $tour = RatePlan::factory()->for($property)->package(0)->create(['tour_facility_id' => $activity->id]);
    $folio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $stay['reservation']->id]);
    $booking = ['property_id' => $property->id, 'reservation_id' => $stay['reservation']->id, 'folio_id' => $folio->id, 'facility_id' => $activity->id];
    FacilityBooking::factory()->create([...$booking, 'tour_rate_plan_id' => $tour->id, 'quantity' => 3, 'unit_amount' => '325.00']);
    FacilityBooking::factory()->create([...$booking, 'included_in_package' => true, 'unit_amount' => null]);
    FrontDeskTestHelper::createOvernightUnit($property, $stay['roomType'], $stay['ratePlan'], $stay['source'], '2026-12-14', '2026-12-17');
    FacilitySession::factory()->create();

    $this->actingAs($stay['staff'])->get(route('reservations.facilities', [$property, $stay['reservation']]))
        ->assertInertia(fn (Assert $page) => $page->component('reservations/facilities')
            ->where('reference', $stay['reservation']->reference)
            ->where('units', [['id' => $stay['unit']->id, 'roomType' => $stay['roomType']->name, 'arrival' => '2026-12-14', 'departure' => '2026-12-17']])
            ->has('sessions', 1)->where("sessions.{$activity->id}.0.startsAt", '09:00')->where("sessions.{$activity->id}.0.endsAt", '12:00')
            ->where('bookings.0.bookedBy', 'person')->where('bookings.0.tour', true)->where('bookings.0.amount', '325.00')
            ->where('bookings.1.tour', false)->where('bookings.1.includedInPackage', true)->where('bookings.1.amount', null));
});

test('the reservation facilities page requires reservation access and hides other properties’ stays', function () {
    $stay = facilityStay();
    $viewer = PropertyTestHelper::addStaff($stay['property'], DefaultRoleEnum::Housekeeping);
    $foreign = Reservation::factory()->create();

    $this->actingAs($viewer)->get(route('reservations.facilities', [$stay['property'], $stay['reservation']]))->assertForbidden();
    $this->actingAs($stay['staff'])->get(route('reservations.facilities', [$stay['property'], $foreign]))->assertNotFound();
});

test('a reservation books a facility on its folio and a full time slot is refused with nothing written', function () {
    $stay = facilityStay();
    $hall = Facility::factory()->for($stay['property'])->create();
    $url = "/p/{$stay['property']->code}/facility-bookings";

    $this->actingAs($stay['staff'])->post($url, bookingInput($stay, $hall))->assertSessionHasNoErrors();
    $booking = FacilityBooking::query()->sole();
    expect($booking->status)->toBe(FacilityBookingStatus::Confirmed)->and($booking->unit_amount)->toBe('1500.00')
        ->and($booking->folio->reservation_id)->toBe($stay['reservation']->id);

    $this->postJson($url, bookingInput($stay, $hall, ['starts_at' => '11:00', 'ends_at' => '13:00']))
        ->assertUnprocessable()->assertJsonPath('error.code', 'facility_full');
    expect(FacilityBooking::query()->count())->toBe(1);
    $this->post($url, bookingInput($stay, $hall, ['starts_at' => '12:00', 'ends_at' => '14:00']))->assertSessionHasNoErrors();
});

test('two reservations racing for the last place of a facility produce one booking and one refusal', function () {
    AuditRace::isolated(static function (): void {
        $stay = facilityStay();
        $other = FrontDeskTestHelper::createOvernightUnit($stay['property'], $stay['roomType'], $stay['ratePlan'], $stay['source'], '2026-12-14', '2026-12-17', $stay['room102']);
        $hall = Facility::factory()->for($stay['property'])->create();
        $reservations = [$stay['reservation']->id, $other['reservation']->id];
        [$propertyId, $facilityId, $actorId] = [$stay['property']->id, $hall->id, $stay['staff']->id];

        $results = AuditRace::run(static function (int $worker) use ($reservations, $propertyId, $facilityId, $actorId): string {
            $reservation = Reservation::query()->where('property_id', $propertyId)->findOrFail($reservations[$worker]);
            $facility = Facility::query()->where('property_id', $propertyId)->findOrFail($facilityId);
            app(SaveFacilityBooking::class)(User::query()->findOrFail($actorId), $reservation, $facility, [
                'booking_date' => '2026-12-15', 'starts_at' => '09:00', 'ends_at' => '12:00', 'quantity' => 1,
            ]);

            return 'booked';
        }, atTransaction: true);

        expect($results)->toEqualCanonicalizing(['booked', 'refused:facility_full']);
        expect(FacilityBooking::query()->where('facility_id', $facilityId)->count())->toBe(1);
    });
});

test('posting twice writes one charge and cancelling a posted booking reverses it exactly once', function () {
    $stay = facilityStay();
    $hall = Facility::factory()->for($stay['property'])->create();
    $booking = FacilityBooking::factory()->create(['property_id' => $stay['property']->id, 'reservation_id' => $stay['reservation']->id, 'facility_id' => $hall->id]);

    $first = app(PostFacilityBooking::class)($stay['staff'], $booking);
    $second = app(PostFacilityBooking::class)($stay['staff'], $booking);
    expect($second->id)->toBe($first->id)->and(FolioLine::query()->where('idempotency_key', 'facility:'.$booking->id)->count())->toBe(1);

    app(CancelFacilityBooking::class)($stay['staff'], $booking);
    app(CancelFacilityBooking::class)($stay['staff'], $booking);
    $lines = FolioLine::query()->where('folio_id', $booking->folio_id)->get();
    expect($lines)->toHaveCount(2)->and($lines->sum(fn (FolioLine $line) => (float) $line->amount))->toBe(0.0)
        ->and($booking->refresh()->status)->toBe(FacilityBookingStatus::Cancelled);
    expect(fn () => app(SaveFacilityBooking::class)($stay['staff'], $stay['reservation'], $hall, ['notes' => 'late'], $booking))
        ->toThrow(ActionRefused::class);
});

test('a posted booking changes only its notes and children', function () {
    $stay = facilityStay();
    $safari = Facility::factory()->byPerson()->for($stay['property'])->create();
    $booking = FacilityBooking::factory()->create(['property_id' => $stay['property']->id, 'reservation_id' => $stay['reservation']->id,
        'facility_id' => $safari->id, 'quantity' => 2]);
    app(PostFacilityBooking::class)($stay['staff'], $booking);

    app(SaveFacilityBooking::class)($stay['staff'], $stay['reservation'], $safari, ['notes' => 'vegetarian', 'children' => 1], $booking);
    expect($booking->refresh()->notes)->toBe('vegetarian')->and($booking->children)->toBe(1);
    expect(fn () => app(SaveFacilityBooking::class)($stay['staff'], $stay['reservation'], $safari, ['quantity' => 1], $booking))
        ->toThrow(ActionRefused::class);
});

test('changing stay dates moves bookings together and a date change that cannot fit refuses all of them', function () {
    $stay = facilityStay();
    $safari = Facility::factory()->byPerson()->for($stay['property'])->create(['capacity' => 2]);
    $mine = FacilityBooking::factory()->create(['property_id' => $stay['property']->id, 'reservation_id' => $stay['reservation']->id,
        'facility_id' => $safari->id, 'reservation_unit_id' => $stay['unit']->id, 'booking_date' => '2026-12-15', 'quantity' => 1]);
    FacilityBooking::factory()->create(['property_id' => $stay['property']->id, 'facility_id' => $safari->id, 'booking_date' => '2026-12-16', 'quantity' => 2]);

    expect(fn () => app(ChangeUnitDates::class)($stay['staff'], $stay['unit'], CarbonImmutable::parse('2026-12-15'), CarbonImmutable::parse('2026-12-17')))
        ->toThrow(ActionRefused::class);

    expect($mine->refresh()->booking_date->toDateString())->toBe('2026-12-15')
        ->and($stay['unit']->refresh()->arrival_date->toDateString())->toBe('2026-12-14');
});

test('cancelling the stay cancels its bookings and reverses posted charges once', function () {
    $stay = facilityStay();
    $hall = Facility::factory()->for($stay['property'])->create();
    $booking = FacilityBooking::factory()->create(['property_id' => $stay['property']->id, 'reservation_id' => $stay['reservation']->id,
        'facility_id' => $hall->id, 'reservation_unit_id' => $stay['unit']->id]);
    app(PostFacilityBooking::class)($stay['staff'], $booking);

    app(CancelUnit::class)($stay['staff'], $stay['unit'], doNotCharge: true, reason: 'Guest cancelled');

    expect($booking->refresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and(FolioLine::query()->where('folio_id', $booking->folio_id)->where('source_type', 'facility_booking')->count())->toBe(2);
});

test('booking routes answer 404 with the flag off or in another property and 403 without facilities.book', function () {
    $stay = facilityStay(featureOn: false);
    $hall = Facility::factory()->for($stay['property'])->create();
    $url = "/p/{$stay['property']->code}/facility-bookings";
    $this->actingAs($stay['staff'])->post($url, bookingInput($stay, $hall))->assertNotFound();

    Feature::for($stay['property'])->activate(Facilities::class);
    $viewer = PropertyTestHelper::addStaff($stay['property'], DefaultRoleEnum::Housekeeping);
    $this->actingAs($viewer)->post($url, bookingInput($stay, $hall))->assertForbidden();

    $foreign = facilityStay();
    $this->actingAs($foreign['staff'])->postJson("/p/{$foreign['property']->code}/facility-bookings", bookingInput($stay, $hall))->assertUnprocessable();
    expect(FacilityBooking::query()->count())->toBe(0);
});
