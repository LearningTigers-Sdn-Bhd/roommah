<?php

declare(strict_types=1);

use App\Actions\Registration\SeedRegistrationTerms;
use App\Enums\Onboarding\Step;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Companies\Company;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('the one-time owner setup invitation leads the verified owner to the wizard', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty();
    $this->actingAs($admin)->post(route('admin.properties.owner.invite', $property), ['owner_email' => 'owner@hotel.test'])
        ->assertRedirect();

    $token = '';
    Notification::assertSentOnDemand(StaffInvitationNotification::class, function (StaffInvitationNotification $invitation) use (&$token): bool {
        $token = $invitation->token;

        return true;
    });
    auth()->logout();
    $input = ['name' => 'Property Owner', 'password' => 'Test-owner-password-23', 'password_confirmation' => 'Test-owner-password-23'];
    $url = route('invitations.accept', ['token' => $token]);

    $this->post($url, $input)->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertRedirect(route('property.onboarding.show', $property));
    $this->get(route('property.onboarding.show', $property))
        ->assertInertia(fn (Assert $page) => $page->component('onboarding/wizard')
            ->where('selectedStep', 'basics')->where('progress.requiredDone', 0)
            ->where('progress.requiredTotal', 7)->where('progress.steps.3.blockedBy', 'basics'));

    auth()->logout();
    $this->postJson($url, $input)->assertUnprocessable();
    expect(StaffInvitation::query()->sole()->accepted_at)->not->toBeNull();
});

test('wizard reads and writes require the current property owner', function (): void {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $other = PropertyTestHelper::createProperty();
    $show = route('property.onboarding.show', $property);
    $basics = route('property.onboarding.basics.update', $property);
    $skip = route('property.onboarding.skip', ['property' => $property, 'step' => Step::Taxes]);

    $this->get($show)->assertRedirect(route('login'));
    $waiting = route('property.not-live', $property);
    $this->actingAs($manager)->get($show)->assertRedirect($waiting);
    $this->get($waiting)->assertInertia(fn (Assert $page) => $page->where('onboardingUrl', null));
    $this->actingAs($owner)->get($waiting)
        ->assertInertia(fn (Assert $page) => $page->where('onboardingUrl', route('property.onboarding.show', $property, absolute: false)));
    $this->actingAs($manager);
    $this->getJson($show)->assertForbidden();
    $this->putJson($basics, [])->assertForbidden();
    $this->postJson($skip)->assertForbidden();
    $this->deleteJson($skip)->assertForbidden();

    $this->actingAs($owner)->get(route('property.onboarding.show', $other))->assertNotFound();
    $this->putJson(route('property.onboarding.basics.update', $other), [])->assertNotFound();
    $this->postJson(route('property.onboarding.skip', ['property' => $other, 'step' => Step::Taxes]))->assertNotFound();
    $this->deleteJson(route('property.onboarding.unskip', ['property' => $other, 'step' => Step::Taxes]))->assertNotFound();

    $this->get(route('property.onboarding.show', ['property' => $property, 'step' => 'unknown']))->assertNotFound();
});

test('live and suspended properties refuse wizard writes', function (): void {
    $live = PropertyTestHelper::createProperty(live: true);
    $this->actingAs(PropertyTestHelper::addStaff($live))
        ->get(route('property.onboarding.show', $live))->assertRedirect(route('property.dashboard', $live));
    $this->putJson(route('property.onboarding.basics.update', $live), [])->assertForbidden();

    $live->forceFill(['status' => 'suspended', 'suspended_from_status' => 'live', 'suspended_at' => now()])->save();
    $this->get(route('property.onboarding.show', $live))->assertRedirect(route('property.suspended', $live));
    $this->putJson(route('property.onboarding.basics.update', $live), [])->assertForbidden();
});

test('forms reuse settings validation and wait for their prerequisite steps', function (): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $foreignType = RoomType::factory()->for($other)->create();
    $owner = PropertyTestHelper::addStaff($property);
    $basis = route('property.onboarding.basics.update', $property);
    $roomTypes = route('property.onboarding.room-types.store', $property);
    $rooms = route('property.onboarding.rooms.store', $property);

    $this->actingAs($owner)->postJson($roomTypes, [])->assertUnprocessable()->assertJsonPath('error.code', 'step_locked');
    $this->putJson($basis, [])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->put($basis, ['name' => 'Bay Hotel', 'address_line1' => '12 Beach Road', 'city' => 'Kota Kinabalu'])
        ->assertRedirect(route('property.onboarding.show', ['property' => $property, 'step' => Step::Basics]));
    expect($property->refresh()->name)->toBe('Bay Hotel')
        ->and($property->onboarding_last_activity_at?->equalTo(now()))->toBeTrue();

    $this->post($roomTypes, ['name' => 'King', 'sell_unit' => 'room', 'max_adults' => 2, 'base_occupancy' => 2])->assertRedirect();
    $this->postJson($rooms, ['number' => '101', 'room_type_id' => $foreignType->id])
        ->assertUnprocessable()->assertJsonValidationErrors('room_type_id');
    $this->putJson(route('property.onboarding.room-types.update', ['property' => $property, 'roomType' => $foreignType]), [])
        ->assertNotFound();

    $this->post($rooms, ['number' => '101', 'room_type_id' => $property->roomTypes()->sole()->id])->assertRedirect();
    expect($property->rooms()->sole()->number)->toBe('101')->and($foreignType->rooms()->count())->toBe(0);
});

test('tax answer is reversible and scoped, while required steps refuse skips', function (): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $taxes = route('property.onboarding.skip', ['property' => $property, 'step' => Step::Taxes]);

    $this->actingAs($owner)->postJson($taxes)->assertUnprocessable();
    $property->update(['address_line1' => '12 Beach Road']);
    $this->postJson(route('property.onboarding.skip', ['property' => $property, 'step' => Step::Basics]))->assertUnprocessable();

    $this->post($taxes)->assertRedirect();
    $this->travel(1)->hour();
    $this->post($taxes)->assertRedirect();
    expect(DB::table('onboarding_skips')->where('property_id', $property->id)->count())->toBe(1)
        ->and(DB::table('onboarding_skips')->where('property_id', $other->id)->count())->toBe(0)
        ->and($property->refresh()->onboarding_last_activity_at?->equalTo(now()->subHour()))->toBeTrue();

    $this->get(route('property.onboarding.show', $property))
        ->assertInertia(fn (Assert $page) => $page->where('progress.steps.5.skipped', true)->where('progress.steps.5.state', 'done'));

    $this->delete($taxes)->assertRedirect();
    $this->get(route('property.onboarding.show', $property))
        ->assertInertia(fn (Assert $page) => $page->where('progress.steps.5.skipped', false)->where('progress.steps.5.state', 'not_started'));
});

test('review reflects current inventory and thirty days of pricing with bounded queries', function (): void {
    $property = PropertyTestHelper::createProperty();
    $property->update(['address_line1' => '12 Beach Road']);
    app(SeedRegistrationTerms::class)($property);
    $owner = PropertyTestHelper::addStaff($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->for($type)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($type);
    $now = now($property->settings->time_zone);
    Rate::factory()->forPlanAndRoom($plan, $type)->count(29)->sequence(fn ($sequence) => [
        'date' => $now->addDays($sequence->index)->toDateString(),
    ])->create();

    $this->actingAs($owner)->post(route('property.onboarding.skip', ['property' => $property, 'step' => Step::Taxes]));
    $url = route('property.onboarding.show', $property);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.current', 'basic-rate')->where('progress.requiredDone', 6));

    $finalDay = $now->addDays(29);
    $this->put(route('property.onboarding.basic-rate.update', $property), [
        'from' => $finalDay->toDateString(),
        'to' => $finalDay->toDateString(),
        'plans' => [[
            'rate_plan_id' => $plan->id,
            'room_types' => [[
                'room_type_id' => $type->id,
                'days' => [['weekday' => $finalDay->dayOfWeekIso, 'amount' => '150.00']],
            ]],
        ]],
    ])->assertRedirect(route('property.onboarding.show', ['property' => $property, 'step' => Step::BasicRate]));
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.current', 'review')->where('progress.requiredDone', 7));

    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    $baseline = count(DB::getQueryLog());

    RoomType::factory()->for($property)->count(8)->create();
    $room->forceFill(['archived_at' => now()])->save();
    DB::flushQueryLog();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('progress.current', 'rooms')->where('progress.requiredDone', 5));
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($baseline);
    DB::disableQueryLog();
});

test('company setup uses the city ledger settings action and keeps companies property scoped', function (): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property);
    $foreign = Company::factory()->for($other)->create();
    $url = route('property.onboarding.companies.store', $property);
    $input = ['name' => 'Regional Travel', 'type' => 'travel_agent', 'direct_bill_enabled' => false, 'pays_collected_taxes' => false, 'payment_schedule_enabled' => false];

    $this->actingAs($owner)->postJson($url, $input)->assertUnprocessable()->assertJsonPath('error.code', 'step_locked');
    $property->update(['address_line1' => '12 Beach Road']);
    $this->post($url, $input)->assertRedirect(route('property.onboarding.show', ['property' => $property, 'step' => Step::Companies]));
    $this->putJson(route('property.onboarding.companies.update', ['property' => $property, 'company' => $foreign]), $input)->assertNotFound();
    $this->get(route('property.onboarding.show', $property))->assertInertia(fn (Assert $page) => $page
        ->where('progress.steps.7.step', 'companies')->where('progress.steps.7.state', 'done'));
    $this->post(route('property.onboarding.skip', ['property' => $property, 'step' => Step::Companies]))->assertRedirect();
});
