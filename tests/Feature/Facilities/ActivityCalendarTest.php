<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySession;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Reservations\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;

function activityWorld(): array
{
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-14 10:00:00', 'UTC'));
    $ctx = FrontDeskTestHelper::setupProperty('2026-12-14', autoAssign: false);
    Feature::for($ctx['property'])->activate(Facilities::class);
    $safari = Facility::factory()->byPerson()->activity()->for($ctx['property'])->create(['capacity' => 4, 'needs_guide' => true]);
    FacilitySession::factory()->for($safari)->create(['starts_at' => '09:00:00', 'ends_at' => '12:00:00']);

    return [...$ctx, 'safari' => $safari, 'staff' => PropertyTestHelper::addStaff($ctx['property'], DefaultRoleEnum::Manager),
        'url' => "/p/{$ctx['property']->code}"];
}

function crewPayload(array $overrides = []): array
{
    return [...['date' => '2026-12-15', 'starts_at' => '09:00', 'ends_at' => '12:00'], ...$overrides];
}

test('crew is assigned to a slot once, cleared when emptied, and refused for another property or the same person twice', function () {
    $w = activityWorld();
    $guide = FacilityGuide::factory()->for($w['property'])->create();
    $foreign = FacilityGuide::factory()->create();
    $url = "{$w['url']}/activities/{$w['safari']->id}/crew";

    $this->actingAs($w['staff'])->put($url, crewPayload(['facility_guide_id' => $guide->id]))->assertSessionHasNoErrors();
    expect(FacilitySlotCrew::query()->sole()->facility_guide_id)->toBe($guide->id);

    $this->putJson($url, crewPayload(['facility_guide_id' => $foreign->id]))->assertUnprocessable()->assertJsonValidationErrors('facility_guide_id');
    $this->putJson($url, crewPayload(['facility_guide_id' => $guide->id, 'facility_boatman_id' => $guide->id]))->assertUnprocessable()->assertJsonValidationErrors('facility_boatman_id');
    $this->putJson($url, crewPayload(['starts_at' => '13:00', 'ends_at' => '15:00', 'facility_guide_id' => $guide->id]))->assertUnprocessable();

    $this->put($url, crewPayload())->assertSessionHasNoErrors();
    expect(FacilitySlotCrew::query()->count())->toBe(0);
});

test('a guide or boat with an upcoming slot cannot be archived until reassigned', function () {
    $w = activityWorld();
    $guide = FacilityGuide::factory()->for($w['property'])->create();
    $boat = FacilityBoat::factory()->for($w['property'])->create();
    FacilitySlotCrew::factory()->create(['property_id' => $w['property']->id, 'facility_id' => $w['safari']->id,
        'facility_guide_id' => $guide->id, 'facility_boat_id' => $boat->id]);

    $this->actingAs($w['staff'])->deleteJson("{$w['url']}/settings/activities/guides/{$guide->id}")->assertUnprocessable()->assertJsonPath('error.code', 'guide_has_upcoming_slots');
    $this->deleteJson("{$w['url']}/settings/activities/boats/{$boat->id}")->assertUnprocessable()->assertJsonPath('error.code', 'boat_has_upcoming_slots');

    FacilitySlotCrew::query()->delete();
    $this->delete("{$w['url']}/settings/activities/guides/{$guide->id}")->assertSessionHasNoErrors();
    expect(FacilityGuide::query()->whereKey($guide->id)->exists())->toBeFalse();
});

test('the day sheet hides guest names and notes without guests.view and the timeline marks a full day', function () {
    $w = activityWorld();
    $reservation = Reservation::factory()->for($w['property'])->create();
    FacilityBooking::factory()->create(['property_id' => $w['property']->id, 'reservation_id' => $reservation->id, 'facility_id' => $w['safari']->id,
        'quantity' => 4, 'notes' => 'allergy']);
    $viewer = PropertyTestHelper::addStaff($w['property'], DefaultRoleEnum::Housekeeping);

    $this->actingAs($w['staff'])->getJson("{$w['url']}/facilities/{$w['safari']->id}/day?date=2026-12-15")
        ->assertOk()->assertJsonPath('slots.0.bookings.0.notes', 'allergy');
    $this->actingAs($viewer)->getJson("{$w['url']}/facilities/{$w['safari']->id}/day?date=2026-12-15")->assertForbidden();

    $cells = $this->actingAs($w['staff'])->getJson("{$w['url']}/facilities/timeline?from=2026-12-15&to=2026-12-15")->assertOk()->json('cells');
    expect($cells[0]['full'])->toBeTrue()->and($cells[0]['booked'])->toBe(4);
    $this->get("{$w['url']}/activities?date=2026-12-15")->assertInertia(fn (Assert $page) => $page->component('activities/index')->where('canAssign', true));
});

test('calendar booking options only resolve a reservation from the current property', function () {
    $world = activityWorld();
    $local = Reservation::factory()->for($world['property'])->create();
    $other = Reservation::factory()->for(activityWorld()['property'])->create();
    $url = $world['url'].'/activities?reference=';
    $this->actingAs($world['staff'])->getJson($url.rawurlencode($local->reference))
        ->assertOk()->assertJsonPath('reservationId', $local->id)->assertJsonMissingPath('bookings');
    $this->getJson($url.rawurlencode($other->reference))->assertNotFound();
});

test('activities routes answer 404 while the flag is off', function () {
    $w = activityWorld();
    Feature::for($w['property'])->deactivate(Facilities::class);

    $this->actingAs($w['staff'])->get("{$w['url']}/activities")->assertNotFound();
    $this->getJson("{$w['url']}/facilities/timeline")->assertNotFound();
});
