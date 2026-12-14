<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Features\Facilities;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use App\Models\Platform\Activity;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

test('activity sessions can be added, edited and removed from the sessions tab', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $activity = Facility::factory()->for($property)->byPerson()->create(['name' => 'Night Walk']);
    $parameters = ['property' => $property, 'facility' => $activity];
    $index = route('settings.activities.sessions.index', $parameters);
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $this->post(route('settings.activities.sessions.store', $parameters), ['starts_at' => '20:00', 'ends_at' => '22:00'])
        ->assertRedirect($index)->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Session added.');
    $session = $activity->sessions()->sole();
    expect($session->property_id)->toBe($property->id);
    $parameters['facilitySession'] = $session;

    $this->put(route('settings.activities.sessions.update', $parameters), ['starts_at' => '06:30', 'ends_at' => '08:30'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    expect($session->refresh())->starts_at->toBe('06:30:00')->ends_at->toBe('08:30:00');

    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->component('settings/facilities/sessions')
        ->where('kind', 'activity')
        ->where('facility.id', $activity->id)
        ->where('sessions', [['id' => $session->id, 'startsAt' => '06:30', 'endsAt' => '08:30']]));

    $this->delete(route('settings.activities.sessions.destroy', $parameters))
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $this->assertModelMissing($session);
    expect(Activity::query()->where('property_id', $property->id)->whereIn('event', [
        'facility_session.created', 'facility_session.updated', 'facility_session.deleted',
    ])->orderBy('id')->pluck('event')->all())->toBe(['facility_session.created', 'facility_session.updated', 'facility_session.deleted']);
});

test('split sessions skip existing rows of this facility and drop a short remainder', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $facility = Facility::factory()->for($property)->create(['name' => 'BBQ pit']);
    $other = Facility::factory()->for($property)->create(['name' => 'Other pit']);
    FacilitySession::factory()->for($facility)->create(['starts_at' => '10:00', 'ends_at' => '12:00']);
    FacilitySession::factory()->for($other)->create(['starts_at' => '08:00', 'ends_at' => '10:00']);
    $parameters = ['property' => $property, 'facility' => $facility];
    $index = route('settings.facilities.sessions.index', $parameters);

    $this->actingAs(PropertyTestHelper::addStaff($property))
        ->post(route('settings.facilities.sessions.store', $parameters), ['starts_at' => '08:00', 'ends_at' => '15:00', 'length' => '120'])
        ->assertRedirect($index)->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', '2 sessions added.');

    $this->get($index)->assertInertia(fn (Assert $page) => $page
        ->has('sessions', 3)
        ->where('sessions.0.startsAt', '08:00')->where('sessions.0.endsAt', '10:00')
        ->where('sessions.1.startsAt', '10:00')->where('sessions.1.endsAt', '12:00')
        ->where('sessions.2.startsAt', '12:00')->where('sessions.2.endsAt', '14:00')
        ->where('sessionLengths.3', ['value' => '90', 'label' => '1½ hours']));

    expect(Activity::query()->where('property_id', $property->id)->where('event', 'facility_session.created')->count())->toBe(2);
});

test('invalid ranges and ranges with no new session save nothing', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $facility = Facility::factory()->for($property)->create();
    FacilitySession::factory()->for($facility)->create(['starts_at' => '12:00', 'ends_at' => '13:00']);
    $url = route('settings.facilities.sessions.store', [$property, $facility]);
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $times = ['starts_at' => '12:00', 'ends_at' => '13:00'];
    $this->post($url, $times + ['length' => '120'])
        ->assertSessionHasErrors(['length' => 'A session this long does not fit between From and To.']);
    $this->post($url, $times + ['length' => '60'])
        ->assertSessionHasErrors(['ends_at' => 'This facility already has a session at these times.']);
    $this->post($url, ['starts_at' => '13:00', 'ends_at' => '12:00'])
        ->assertSessionHasErrors(['ends_at' => 'The session must end after it starts.']);
    $this->post($url, ['starts_at' => '25:00', 'ends_at' => '26:00', 'length' => ['60']])
        ->assertSessionHasErrors(['starts_at', 'ends_at', 'length']);

    expect($facility->sessions()->count())->toBe(1);
});

test('changing a session refuses another row with the same times but accepts keeping its own times', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $facility = Facility::factory()->for($property)->create();
    $original = FacilitySession::factory()->for($facility)->create(['starts_at' => '08:00', 'ends_at' => '09:30']);
    FacilitySession::factory()->for($facility)->create(['starts_at' => '09:30', 'ends_at' => '11:00']);
    $url = route('settings.facilities.sessions.update', [$property, $facility, $original]);
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $this->put($url, ['starts_at' => '09:30', 'ends_at' => '11:00'])
        ->assertSessionHasErrors(['ends_at' => 'This facility already has a session at these times.']);
    expect($original->refresh())->starts_at->toBe('08:00:00')->ends_at->toBe('09:30:00');

    $this->put($url, ['starts_at' => '08:00', 'ends_at' => '09:30'])->assertSessionHasNoErrors();
});

test('settings sessions require access to their property, facility and kind', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(Facilities::class);
    $facility = Facility::factory()->for($property)->create();
    $sibling = Facility::factory()->for($property)->create();
    $session = FacilitySession::factory()->for($sibling)->create();
    $foreign = Facility::factory()->create();
    $store = route('settings.facilities.sessions.store', [$property, $facility]);
    $times = ['starts_at' => '06:30', 'ends_at' => '08:30'];
    $this->actingAs(PropertyTestHelper::addStaff($property));

    $this->get(route('settings.facilities.sessions.index', [$property, $foreign]))->assertNotFound();
    $this->get(route('settings.activities.sessions.index', [$property, $facility]))->assertNotFound();
    $this->put(route('settings.facilities.sessions.update', [$property, $facility, $session]), $times)->assertNotFound();
    $this->delete(route('settings.facilities.sessions.destroy', [$property, $facility, $session]))->assertNotFound();
    $this->assertModelExists($session);

    $this->actingAs(PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk))->post($store, $times)->assertForbidden();
    Feature::for($property)->deactivate(Facilities::class);
    $this->actingAs(PropertyTestHelper::addStaff($property))->post($store, $times)->assertNotFound();

    expect($facility->sessions()->exists())->toBeFalse();
});
