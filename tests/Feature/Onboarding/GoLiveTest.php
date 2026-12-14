<?php

declare(strict_types=1);

use App\Actions\Platform\UpdatePlatformSettings;
use App\Actions\Registration\SeedRegistrationTerms;
use App\Enums\Onboarding\GoLiveDecision;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Onboarding\GoLiveReview;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Notifications\Onboarding\GoLiveReviewNotice;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function readyForGoLive(): Property
{
    $property = PropertyTestHelper::createProperty();
    $property->update(['address_line1' => '100 Beach Road']);
    app(SeedRegistrationTerms::class)($property);
    $type = RoomType::factory()->for($property)->create();
    Room::factory()->for($property)->for($type)->create();
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($type);

    $now = now('Asia/Kuala_Lumpur');
    Rate::factory()->forPlanAndRoom($plan, $type)->count(32)->sequence(fn ($sequence) => [
        'date' => $now->addDays($sequence->index)->toDateString(),
    ])->create();

    return $property;
}

test('an owner can open the first business date directly once setup is ready', function (): void {
    $property = readyForGoLive();
    $owner = PropertyTestHelper::addStaff($property);
    $this->actingAs($owner)->postJson(route('property.onboarding.go-live.submit', $property))
        ->assertUnprocessable()->assertJsonPath('error.code', 'setup_incomplete');

    $this->post(route('property.onboarding.skip', ['property' => $property, 'step' => 'taxes']))->assertRedirect();
    $this->post(route('property.onboarding.go-live.submit', $property))->assertRedirect(route('property.dashboard', $property));

    expect($property->refresh()->status)->toBe(PropertyStatus::Live)
        ->and($property->businessDates()->sole()->date->toDateString())->toBe(now('Asia/Kuala_Lumpur')->toDateString());
    $this->postJson(route('property.onboarding.go-live.submit', $property))->assertForbidden();
    expect($property->businessDates()->count())->toBe(1);
});

test('approval holds setup read-only and opens just one business date chosen by the admin', function (): void {
    Notification::fake();
    app(UpdatePlatformSettings::class)(true);
    $property = readyForGoLive();
    $owner = PropertyTestHelper::addStaff($property);
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($owner)->post(route('property.onboarding.skip', ['property' => $property, 'step' => 'taxes']))->assertRedirect();
    $this->post(route('property.onboarding.go-live.submit', $property))->assertRedirect();
    expect($property->refresh()->status)->toBe(PropertyStatus::PendingApproval)->and($property->businessDates()->count())->toBe(0);
    Notification::assertSentTo($admin, GoLiveReviewNotice::class);
    $this->get(route('property.onboarding.show', $property))
        ->assertInertia(fn (Assert $page) => $page->where('selectedStep', 'review')->where('readOnly', true)->where('review.decision', null));
    $this->putJson(route('property.settings.profile.update', $property), ['name' => 'Attempted edit'])->assertForbidden();
    $this->postJson(route('admin.properties.go-live.approve', $property))->assertNotFound();
    $this->actingAs($admin)->postJson(route('admin.properties.go-live', $property))->assertUnprocessable();
    $this->get(route('admin.properties.go-live.review', $property))->assertInertia(fn (Assert $page) => $page
        ->component('admin/properties/go-live-review')->where('progress.requiredDone', 7));

    $approve = route('admin.properties.go-live.approve', $property);
    $this->postJson($approve, ['opening_date' => now()->addDay()->toDateString()])->assertUnprocessable();
    $this->postJson($approve, ['opening_date' => now()->subDays(8)->toDateString()])->assertUnprocessable()
        ->assertJsonPath('error.code', 'opening_date_too_early');
    $openingDate = now()->subDay()->toDateString();
    $this->post($approve, ['opening_date' => $openingDate])->assertRedirect(route('admin.properties.show', $property));
    $this->postJson($approve)->assertConflict();

    expect(GoLiveReview::forProperty($property)->sole()->decision)->toBe(GoLiveDecision::Approved)
        ->and($property->businessDates()->sole()->date->toDateString())->toBe($openingDate);
});

test('request rejection records flags and an owner can withdraw a later request', function (): void {
    app(UpdatePlatformSettings::class)(true);
    $property = readyForGoLive();
    $owner = PropertyTestHelper::addStaff($property);
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $manager = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
    $submit = route('property.onboarding.go-live.submit', $property);
    $withdraw = route('property.onboarding.go-live.withdraw', $property);
    $reject = route('admin.properties.go-live.reject', $property);

    $this->actingAs($owner)->post(route('property.onboarding.skip', ['property' => $property, 'step' => 'taxes']))->assertRedirect();
    $this->post($submit)->assertRedirect();
    $this->actingAs($manager)->deleteJson($withdraw)->assertForbidden();
    $this->actingAs($admin)->postJson($reject, ['flags' => ['review']])->assertJsonValidationErrors(['note', 'flags.0']);
    $this->post($reject, ['note' => 'Confirm registration details.', 'flags' => ['basics']])->assertRedirect();

    $this->actingAs($owner)->get(route('property.onboarding.show', $property))->assertInertia(fn (Assert $page) => $page
        ->where('review.decision', 'rejected')->where('review.flags', ['basics'])->where('readOnly', false));

    $this->post($submit)->assertRedirect();
    $this->delete($withdraw)->assertRedirect();
    expect($property->refresh()->status)->toBe(PropertyStatus::Onboarding)
        ->and($property->businessDates()->count())->toBe(0)
        ->and(GoLiveReview::forProperty($property)->latest('id')->get()->pluck('decision')->all())
        ->toBe([GoLiveDecision::Withdrawn, GoLiveDecision::Rejected]);
});

test('live setup recommendations can be dismissed once and only at the current property', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $route = route('property.setup-recommendations.dismiss', ['property' => $property, 'item' => 'logo']);

    $this->actingAs($staff)->postJson($route)->assertForbidden();
    $this->actingAs($owner)->postJson(route('property.setup-recommendations.dismiss', ['property' => $other, 'item' => 'logo']))->assertNotFound();
    $this->getJson(route('property.setup-recommendations.index', $property))->assertOk()
        ->assertJsonPath('items.0.dismissed', false);
    $this->post($route)->assertRedirect();
    $this->post($route)->assertRedirect();
    $this->getJson(route('property.setup-recommendations.index', $property))->assertOk()
        ->assertJsonPath('items.0.dismissed', true);
});
