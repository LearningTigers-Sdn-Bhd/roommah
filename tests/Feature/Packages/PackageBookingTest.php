<?php

declare(strict_types=1);

use App\Actions\Facilities\CancelFacilityBooking;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Folio\PostRoomCharges;
use App\Actions\Folio\PostScheduledAddOns;
use App\Actions\Packages\ReversePackageNights;
use App\Enums\Companies\CompanyAccess;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Features\Packages;
use App\Features\Transportation;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilitySession;
use App\Models\Folio\FolioLine;
use App\Models\Guests\Guest;
use App\Models\Property\PropertyGroup;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanActivity;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\Reservation;
use App\Models\Staff\Role;
use App\Services\Reservations\ReservationFolioProjection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Tests\Support\FrontDeskTestHelper;
use Tests\Support\PropertyTestHelper;
use Tests\Support\TransportationTestHelper;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00'));
    $this->ctx = FrontDeskTestHelper::setupProperty('2026-12-14', false);
    $property = $this->ctx['property'];
    $this->owner = PropertyTestHelper::addStaff($property);
    $this->actingAs($this->owner);
    Feature::for($property)->activate(Packages::class);
    Feature::for($property)->activate(Facilities::class);
    $this->url = "/p/$property->code/packages";
    $this->plan = RatePlan::factory()->for($property)->package(2)->create();
    $room = $this->ctx['roomType'];
    $this->plan->roomTypes()->attach($room);
    PackagePrice::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $this->plan->id, 'room_type_id' => $room->id, 'amount' => '600.01']);
    $this->data = ['rate_plan_id' => $this->plan->id, 'guest_id' => Guest::factory()->for($property)->create()->id, 'arrival' => '2026-12-14', 'rooms' => [['room_type_id' => $room->id, 'adults' => 1]]];
});

it('reads package inclusions once for the entire stay', function (): void {
    $property = $this->ctx['property'];
    RatePlanInclusion::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $this->plan->id, 'allocated_amount' => '25.00']);
    $id = $this->postJson($this->url, $this->data)->assertCreated()->json('reservation_id');
    $reservation = $property->reservations()->findOrFail($id);
    $this->get(route('reservations.show', [$property->code, $reservation]))->assertInertia(fn (AssertableInertia $page) => $page->where('packageStay', true));
    expect($reservation->units()->sole()->nights()->count())->toBe(2);

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        app(ReservationFolioProjection::class)->forReservation($property, $reservation);
        $reads = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'from "rate_plan_inclusions"'));
        expect($reads)->toHaveCount(1);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

it('books, moves and cancels an included activity with the stay', function (): void {
    $property = $this->ctx['property'];
    $facility = Facility::factory()->for($property)->byPerson()->create();
    $session = FacilitySession::factory()->for($facility)->create();
    RatePlanActivity::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $this->plan->id, 'facility_id' => $facility->id, 'facility_session_id' => $session->id, 'day_offset' => 0, 'is_default_selected' => true]);
    $this->postJson($this->url.'/quote', $this->data)->assertOk()->assertJsonPath('total', '600.01');
    $id = $this->postJson($this->url, [...$this->data, 'total' => '0.01'])->assertCreated()->json('reservation_id');
    $unit = Reservation::findOrFail($id)->units()->sole();
    $booking = FacilityBooking::where('reservation_id', $id)->sole();
    expect($booking->included_in_package)->toBeTrue()->and($booking->unit_amount)->toBeNull();
    $this->putJson($this->url."/$id/dates", ['arrival' => '2026-12-15'])->assertOk();
    expect($unit->nights()->orderBy('date')->pluck('amount')->all())->toBe(['300.01', '300.00'])
        ->and($booking->refresh()->booking_date->toDateString())->toBe('2026-12-15');
    for ($i = 0; $i < 2; $i++) {
        $this->postJson($this->url."/$id/cancel")->assertOk();
    }
    expect($unit->refresh()->status)->toBe(UnitStatus::Cancelled)->and($booking->refresh()->cancelled_at)->not->toBeNull();
});

it('offers desk tours only to eligible reservations at this property', function (): void {
    $property = $this->ctx['property'];
    $facility = Facility::factory()->for($property)->byPerson()->create();
    $tour = RatePlan::factory()->for($property)->package(0)->create([
        'tour_facility_id' => $facility->id, 'company_access' => CompanyAccess::All, 'company_at_desk' => true,
    ]);
    $company = Company::factory()->for($property)->create();
    $reservation = Reservation::factory()->for($property)->create(['company_id' => $company->id]);
    $other = Reservation::factory()->create();

    $this->getJson($this->url.'/tours')->assertOk()->assertJsonCount(0, 'plans');
    $this->getJson($this->url.'/tours/'.$reservation->id)->assertOk()->assertJsonPath('plans.0.id', $tour->id);
    $this->getJson($this->url.'/tours/'.$other->id)->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))
        ->getJson($this->url.'/tours/'.$reservation->id)->assertForbidden();
});

it('limits selected company tours by desk permission and market', function (): void {
    $property = $this->ctx['property'];
    $facility = Facility::factory()->for($property)->byPerson()->create();
    $parent = RatePlan::factory()->for($property)->package(0)->create();
    $tour = RatePlan::factory()->for($property)->package(0)->create([
        'parent_rate_plan_id' => $parent->id, 'derivation' => 'percent', 'derivation_value' => '-10.00',
        'tour_facility_id' => $facility->id, 'company_access' => CompanyAccess::Selected, 'company_market' => 'local',
    ]);
    $company = Company::factory()->for($property)->create(['market' => 'local']);
    $reservation = Reservation::factory()->for($property)->create(['company_id' => $company->id]);
    $url = $this->url.'/tours/'.$reservation->id;
    $tour->companies()->attach($company->id, ['at_desk' => false, 'in_portal' => true]);
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'plans');

    $tour->companies()->updateExistingPivot($company->id, ['at_desk' => true]);
    $this->getJson($url)->assertOk()->assertJsonPath('plans.0.id', $tour->id);

    $company->update(['market' => 'international']);
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'plans');
});

it('applies the event payer to both the tour list and the booking', function (): void {
    $property = $this->ctx['property'];
    $facility = Facility::factory()->for($property)->byPerson()->create();
    $tour = RatePlan::factory()->for($property)->package(0)->create([
        'tour_facility_id' => $facility->id, 'company_access' => CompanyAccess::All, 'company_at_desk' => true,
    ]);
    PackagePrice::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $tour->id, 'room_type_id' => null, 'amount' => '300.00']);
    $company = Company::factory()->for($property)->create();
    $event = Event::factory()->for($property)->create(['payer_company_id' => $company->id, 'payer_guest_id' => null]);
    $guestEvent = Event::factory()->for($property)->create();
    $data = ['rate_plan_id' => $tour->id, 'booking_date' => '2026-12-20', 'starts_at' => '09:00', 'ends_at' => '11:00', 'adults' => 2];
    $url = $this->url.'/tours';

    $this->postJson($url, ['event_id' => $guestEvent->id, ...$data])->assertNotFound();
    $this->postJson($url, ['event_id' => $event->id, ...$data])->assertCreated()->assertJsonPath('amount', '600.00');
    $this->getJson($url.'/events/'.$event->id)->assertOk()->assertJsonPath('plans.0.id', $tour->id);
    $this->getJson($url.'/events/'.$guestEvent->id)->assertOk()->assertJsonCount(0, 'plans');
    $this->getJson($url.'/events/'.Event::factory()->create()->id)->assertNotFound();
    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping))
        ->getJson($url.'/events/'.$event->id)->assertForbidden();
});

it('uses a derived tour price once for the party and reverses it once', function (): void {
    $p = $this->ctx['property'];
    $stay = FrontDeskTestHelper::createOvernightUnit($p, $this->ctx['roomType'], $this->ctx['ratePlan'], $this->ctx['source'], '2026-12-14', '2026-12-17', $this->ctx['room101']);
    $facility = Facility::factory()->for($p)->byPerson()->create();
    $parent = RatePlan::factory()->for($p)->package(0)->create();
    $plan = RatePlan::factory()->for($p)->package(0)->create(['parent_rate_plan_id' => $parent->id, 'derivation' => 'percent', 'derivation_value' => '-10.00', 'tour_facility_id' => $facility->id]);
    PackagePrice::factory()->create(['property_id' => $p->id, 'rate_plan_id' => $parent->id, 'room_type_id' => null, 'amount' => '300.00']);
    $this->getJson($this->url.'/tours')->assertOk()->assertJsonFragment(['id' => $plan->id]);
    $id = $this->postJson($this->url.'/tours', ['reservation_id' => $stay['reservation']->id, 'rate_plan_id' => $plan->id, 'booking_date' => '2026-12-14', 'starts_at' => '09:00', 'ends_at' => '11:00', 'adults' => 2, 'unit_amount' => '0.01'])->assertCreated()->assertJsonPath('amount', '540.00')->json('facility_booking_id');
    $booking = FacilityBooking::findOrFail($id);
    $line = app(PostFacilityBooking::class)($this->owner, $booking);
    expect(app(PostFacilityBooking::class)($this->owner, $booking)->id)->toBe($line->id)
        ->and($line->amount)->toBe('540.00')->and($line->posting_date->toDateString())->toBe('2026-12-14');
    app(CancelFacilityBooking::class)($this->owner, $booking);
    app(CancelFacilityBooking::class)($this->owner, $booking);
    expect(FolioLine::where('reversal_of_id', $line->id)->count())->toBe(1);
});

it('checks both properties again and books partner nights at zero', function (): void {
    $other = FrontDeskTestHelper::setupProperty('2026-12-14', false);
    $p = $this->ctx['property'];
    $partner = $other['property'];
    $group = PropertyGroup::factory()->create();
    foreach ([$p, $partner] as $property) {
        $property->forceFill(['property_group_id' => $group->id])->save();
    }
    $other['ratePlan']->update(['is_complimentary' => true]);
    $legs = [['leg_property_id' => $p->id, 'default_nights' => 1], ['leg_property_id' => $partner->id, 'partner_rate_plan_id' => $other['ratePlan']->id, 'default_nights' => 1]];
    $setup = "/p/$p->code/settings/rate-plans/".$this->plan->id.'/package';
    $this->getJson($this->url.'/plans')->assertOk()->assertJsonPath('plans.0.id', $this->plan->id);
    $this->getJson($this->url.'/plans/'.$other['ratePlan']->id)->assertNotFound();
    $options = "/p/$p->code/settings/rate-plans/package-partners/$partner->id";
    $this->getJson($options)->assertNotFound();
    $this->putJson($setup, ['legs' => $legs])->assertNotFound();
    PropertyTestHelper::addStaff($partner, DefaultRoleEnum::Owner, $this->owner);
    $this->getJson($options)->assertOk()->assertJsonPath('plans.0.id', $other['ratePlan']->id);
    $this->putJson($setup, ['legs' => $legs])->assertRedirect();
    $this->getJson($this->url.'/plans/'.$this->plan->id)->assertOk()->assertJsonPath('legs.1.rooms.0.id', $other['roomType']->id);
    $this->data['rooms'][0]['partner_rooms'] = [$partner->id => $other['roomType']->id];
    $this->actingAs(PropertyTestHelper::addStaff($p))->postJson($this->url, $this->data)->assertNotFound();
    $this->getJson($this->url.'/plans/'.$this->plan->id)->assertNotFound();
    expect($p->reservations()->count())->toBe(0);
    $this->actingAs($this->owner)->postJson($this->url, $this->data)->assertCreated();
    expect($partner->reservations()->sole()->units()->sole()->nights()->sole()->amount)->toBe('0.00')
        ->and($p->reservations()->sole()->units()->sole()->nights()->sole()->amount)->toBe('600.01');
});

it('posts each component on the open date and reverses both exactly once', function (): void {
    $p = $this->ctx['property'];
    RatePlanInclusion::factory()->create(['property_id' => $p->id, 'rate_plan_id' => $this->plan->id, 'allocated_amount' => '25.00']);
    $id = $this->postJson($this->url, $this->data)->assertCreated()->json('reservation_id');
    $unit = $p->reservations()->findOrFail($id)->units()->sole();
    $unit->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();
    $date = CarbonImmutable::parse('2026-12-14');
    for ($i = 0; $i < 2; $i++) {
        $result = app(PostRoomCharges::class)($this->owner, $unit, $date);
        expect($result->refusal)->toBeNull();
    }
    $lines = FolioLine::where('property_id', $p->id)->where('source_type', 'unit_night')->orderBy('id')->get();
    expect($lines->pluck('amount')->all())->toBe(['275.01', '25.00'])
        ->and($lines->first()->posting_date->toDateString())->toBe('2026-12-14');
    for ($i = 0; $i < 2; $i++) {
        app(ReversePackageNights::class)($this->owner, $unit);
    }
    expect(FolioLine::whereIn('reversal_of_id', $lines->modelKeys())->count())->toBe(2);
});

it('posts a transport fare twice and cancels the package with only one reversal', function (): void {
    $p = $this->ctx['property'];
    Feature::for($p)->activate(Transportation::class, ['road']);
    $id = $this->postJson($this->url, $this->data)->assertCreated()->json('reservation_id');
    $unit = $p->reservations()->findOrFail($id)->units()->sole();
    $fare = TransportationTestHelper::fare($p, 'Shuttle');
    $route = TransportationTestHelper::road($p, $fare);
    $this->put("/p/$p->code/reservations/$id/units/$unit->id/transport/road/in", ['charge_type' => 'per_person', 'transport_route_id' => $route->id, 'time' => '08:30'])->assertSessionHasNoErrors();
    $addOn = $unit->addOns()->sole();
    $unit->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();
    for ($i = 0; $i < 2; $i++) {
        $result = app(PostScheduledAddOns::class)->post($this->owner, $p, $addOn->id);
        expect($result->refusal)->toBeNull();
    }
    $line = FolioLine::where('property_id', $p->id)->where('idempotency_key', 'addon:'.$addOn->id)->sole();
    expect($line->posting_date->toDateString())->toBe('2026-12-14');
    for ($i = 0; $i < 2; $i++) {
        app(ReversePackageNights::class)($this->owner, $unit);
    }
    expect(FolioLine::where('reversal_of_id', $line->id)->count())->toBe(1);
});

it('refuses disabled package routes and staff without permission', function (string $method, string $suffix): void {
    $p = $this->ctx['property'];
    $id = $this->postJson($this->url, $this->data)->assertCreated()->json('reservation_id');
    $url = $this->url.str_replace(['{id}', '{plan}'], [(string) $id, (string) $this->plan->id], $suffix);
    Feature::for($p)->deactivate(Packages::class);
    $this->json($method, $url)->assertNotFound();
    Feature::for($p)->activate(Packages::class);
    $this->actingAs(PropertyTestHelper::addStaff($p, DefaultRoleEnum::Housekeeping))->json($method, $url)->assertForbidden();
})->with([['POST', ''], ['POST', '/quote'], ['PUT', '/{id}/dates'], ['POST', '/{id}/cancel'], ['POST', '/tours'], ['GET', '/plans'], ['GET', '/plans/{plan}'], ['GET', '/tours']]);

it('requires facilities permission for both selected and default activities', function (): void {
    $property = $this->ctx['property'];
    $activity = RatePlanActivity::factory()->create(['property_id' => $property->id, 'rate_plan_id' => $this->plan->id,
        'facility_id' => Facility::factory()->for($property)->create()->id, 'is_default_selected' => true]);
    $role = Role::query()->create(['property_id' => $property->id, 'name' => 'Reservations only', 'guard_name' => 'web']);
    setPermissionsTeamId($property->id);
    $role->givePermissionTo('reservations.manage');
    $this->actingAs(PropertyTestHelper::addStaff($property, $role));
    $this->postJson($this->url, $this->data)->assertForbidden();
    $this->postJson($this->url, [...$this->data, 'activity_ids' => [$activity->id]])->assertForbidden();
    expect($property->reservations()->count())->toBe(0);
    $this->postJson($this->url, [...$this->data, 'activity_ids' => []])->assertCreated();
});

it('rolls the reservation back when the selected activity belongs to another plan', function (): void {
    $other = RatePlanActivity::factory()->create();
    $this->postJson($this->url, [...$this->data, 'activity_ids' => [$other->id]])->assertNotFound();
    expect($this->ctx['property']->reservations()->count())->toBe(0);
});

it('cannot quote, sell, move, cancel or book a tour across property boundaries', function (): void {
    $other = PropertyTestHelper::createProperty();
    $plan = RatePlan::factory()->for($other)->package()->create();
    $reservation = Reservation::factory()->for($other)->create();
    $data = [...$this->data, 'rate_plan_id' => $plan->id];
    $this->postJson($this->url.'/quote', $data)->assertNotFound();
    $this->postJson($this->url, $data)->assertNotFound();
    $this->putJson($this->url."/$reservation->id/dates", ['arrival' => '2026-12-20'])->assertNotFound();
    $this->postJson($this->url."/$reservation->id/cancel")->assertNotFound();
    $this->postJson($this->url.'/tours', ['reservation_id' => $reservation->id, 'rate_plan_id' => $plan->id, 'booking_date' => '2026-12-14', 'starts_at' => '09:00', 'ends_at' => '11:00', 'adults' => 1])->assertNotFound();
});
