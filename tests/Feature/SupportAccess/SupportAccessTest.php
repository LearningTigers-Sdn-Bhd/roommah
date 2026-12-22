<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Platform\Partner;
use App\Models\Platform\SupportAccessSession;
use App\Models\User;
use App\Notifications\Onboarding\SupportMoneyCorrected;
use App\Services\Onboarding\SupportAccess;
use App\Services\Onboarding\SupportRestrictions;
use App\Support\SupportViewer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('support access requires confirmed two-factor, owner consent and a local active staff member', function (): void {
    Notification::fake();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $foreign = PropertyTestHelper::addStaff($other);
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $options = route('support.access.options', $property);
    $this->actingAs($foreign)->getJson($options)->assertNotFound();
    $this->actingAs($admin)->getJson($options)->assertOk()->assertJsonCount(1, 'staff')->assertJsonPath('staff.0.id', $owner->id)
        ->assertJsonPath('staff.0.role', 'Owner')->assertJsonPath('staff.0.isOwner', true);
    $this->postJson(route('support.access.start', $property), ['staff_id' => $owner->id, 'reason' => 'support', 'note' => str_repeat('a', 201)])->assertJsonValidationErrors('note');
    $url = route('support.access.start', $property);
    $input = ['staff_id' => $owner->id, 'reason' => 'support'];

    $this->actingAs(User::factory()->admin()->create())->postJson($url, $input)->assertForbidden();
    $this->actingAs($admin)->postJson($url, ['staff_id' => $foreign->id, 'reason' => 'support'])->assertNotFound();
    $this->postJson($url, ['staff_id' => $owner->id])->assertJsonValidationErrors('reason');

    // The Owner's switch stops partners, not the platform.
    $property->settings()->update(['allow_support_access' => false]);
    $partnerUser = User::factory()->withTwoFactor()->create();
    $partner = Partner::factory()->active()->create(['user_id' => $partnerUser->id]);
    $property->forceFill(['partner_id' => $partner->id])->save();
    $this->actingAs($partnerUser)->postJson($url, $input)->assertForbidden();
    expect(SupportAccessSession::query()->count())->toBe(0)
        ->and(app(SupportAccess::class)->hotelName($partnerUser))->toBe($partner->name)
        ->and(app(SupportAccess::class)->hotelName($admin))->toBe(SupportViewer::HOTEL_NAME);
    $this->actingAs($admin)->getJson($options)->assertJsonPath('allowed', true);
    Notification::assertNothingSent();
});

test('support can change the property, is kept off credentials and account pages, and audits the real actor', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $profile = route('property.settings.profile', $property);

    $this->actingAs($admin)->post(route('support.access.start', $property), [
        'staff_id' => $owner->id, 'reason' => 'setup_check', 'note' => 'Verify room setup',
    ])->assertRedirect(route('property.dashboard', $property));
    Notification::assertNothingSent();
    $this->travel(5)->hours();
    $this->get($profile)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('supportAccess.actorName', $admin->name)->where('supportAccess.staffName', $owner->name));
    $this->assertAuthenticatedAs($admin);

    $this->get(route('property.settings.roles.index', $property))->assertOk();
    $this->postJson(route('property.settings.roles.store', $property), [])->assertForbidden();
    $this->postJson(route('settings.webhooks.store', $property), [])->assertForbidden();
    $this->getJson(route('admin.search', ['q' => $other->code]))->assertForbidden()->assertJsonMissingPath('hits');
    $this->getJson(route('security.edit'))->assertForbidden();
    $this->putJson(route('user-password.update'), [])->assertForbidden();
    $this->getJson(route('property.settings.profile', $other))->assertNotFound();
    // Writes reach validation, so the route is open.
    $this->putJson(route('property.settings.profile.update', $property), [])->assertUnprocessable();
    $this->putJson(route('property.settings.general.update', $property), ['allow_support_money_corrections' => false])
        ->assertJsonValidationErrors('allow_support_money_corrections');

    $this->post(route('support.access.end'))->assertRedirect(route('admin.properties.show', $property));
    expect(SupportAccessSession::query()->sole()->ended_at)->not->toBeNull();
    $events = Activity::query()->where('property_id', $property->id)->where('event', 'like', 'support.%')->orderBy('id')->get();
    expect($events->pluck('causer_id')->map(intval(...))->unique()->values()->all())->toBe([$admin->id])
        ->and($events->first()->properties->get('note'))->toBe('Verify room setup');
    $this->get($profile)->assertNotFound();
});

test('refunds and voids during support follow the Owner switch', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $property->settings()->update(['allow_support_money_corrections' => false]);
    $this->actingAs($admin)->post(route('support.access.start', $property), ['staff_id' => $owner->id, 'reason' => 'support']);
    // Any change that carries a refund counts as a money correction.
    $url = route('property.settings.general.update', $property);

    $this->putJson($url, ['refund_amount' => '10.00'])->assertForbidden();
    Notification::assertNotSentTo($owner, SupportMoneyCorrected::class);

    $property->settings()->update(['allow_support_money_corrections' => true]);
    $this->put($url, ['refund_amount' => '10.00'])->assertRedirect();
    Notification::assertSentTo($owner, SupportMoneyCorrected::class);
});

test('only route names that exist are restricted', function (): void {
    $names = collect(Route::getRoutes()->getRoutesByName())->keys();
    $lists = (new ReflectionClass(SupportRestrictions::class))->getConstants();

    foreach (Arr::flatten($lists) as $pattern) {
        expect($names->contains(fn (string $name): bool => Str::is($pattern, $name)))->toBeTrue($pattern);
    }
});

test('partner support grants stop when the property is reassigned', function (): void {
    Notification::fake();
    $partnerUser = User::factory()->withTwoFactor()->create();
    $partner = Partner::factory()->active()->create(['user_id' => $partnerUser->id]);
    $otherPartner = Partner::factory()->active()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $property->forceFill(['partner_id' => $partner->id])->save();
    $other->forceFill(['partner_id' => $otherPartner->id])->save();
    $staff = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    PropertyTestHelper::addStaff($property);
    $input = ['staff_id' => $staff->id, 'reason' => 'support'];

    $this->actingAs($partnerUser)->postJson(route('support.access.start', $other), $input)->assertNotFound();
    $this->post(route('support.access.start', $property), $input)->assertRedirect();
    $this->getJson(route('admin.dashboard'))->assertForbidden();

    $property->forceFill(['partner_id' => $otherPartner->id])->save();
    $this->getJson(route('property.dashboard', $property))->assertForbidden();
    expect(SupportAccessSession::query()->sole()->ended_at)->not->toBeNull();
});

test('support cannot search or write guest ID documents', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $guest = Guest::factory()->for($property)->create();
    $this->actingAs($admin)->post(route('support.access.start', $property), ['staff_id' => $owner->id, 'reason' => 'support']);

    $this->postJson(route('guests.document-search', $property), ['number' => '900101121234'])->assertForbidden();
    $this->putJson(route('guests.update', [$property, $guest]), [
        'full_name' => 'Changed', 'identity_type' => 'mykad', 'identity_number' => '900101121234',
    ])->assertForbidden();
    $this->get(route('guests.show', [$property, $guest]))
        ->assertInertia(fn (Assert $page) => $page->where('canViewDocuments', false));
});
