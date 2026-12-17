<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Platform\Activity;
use App\Models\Platform\Partner;
use App\Models\Platform\SupportAccessSession;
use App\Models\User;
use App\Notifications\Onboarding\SupportAccessStarted;
use Illuminate\Support\Facades\Notification;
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
        ->assertJsonPath('staff.0.role', 'Owner')->assertJsonPath('minutes', 30)->assertJsonPath('staff.0.isOwner', true);
    $this->postJson(route('support.access.start', $property), ['staff_id' => $owner->id, 'reason' => 'support', 'note' => str_repeat('a', 201)])->assertJsonValidationErrors('note');
    $url = route('support.access.start', $property);
    $input = ['staff_id' => $owner->id, 'reason' => 'support'];

    $this->actingAs(User::factory()->admin()->create())->postJson($url, $input)->assertForbidden();
    $this->actingAs($admin)->postJson($url, ['staff_id' => $foreign->id, 'reason' => 'support'])->assertNotFound();
    $this->postJson($url, ['staff_id' => $owner->id])->assertJsonValidationErrors('reason');

    $property->settings()->update(['allow_support_access' => false]);
    $this->getJson($options)->assertJsonPath('allowed', false)->assertJsonCount(0, 'staff');
    $this->postJson($url, $input)->assertForbidden();
    expect(SupportAccessSession::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('read-only support access blocks passwords, roles, security and payouts and audits the real actor', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $profile = route('property.settings.profile', $property);

    $this->actingAs($admin)->post(route('support.access.start', $property), [
        'staff_id' => $owner->id, 'reason' => 'setup_check', 'note' => 'Verify room setup',
    ])->assertRedirect(route('property.dashboard', $property));
    Notification::assertSentTo($owner, SupportAccessStarted::class);
    $this->get($profile)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('supportAccess.actorName', $admin->name)->where('supportAccess.staffName', $owner->name));
    $this->assertAuthenticatedAs($admin);

    $this->getJson(route('admin.search', ['q' => $other->code]))->assertForbidden()->assertJsonMissingPath('hits');
    $this->getJson(route('property.settings.roles.index', $property))->assertForbidden();
    $this->getJson(route('security.edit'))->assertForbidden();
    $this->putJson(route('user-password.update'), [])->assertForbidden();
    $this->getJson(route('finance.owner-statements.index', $property))->assertForbidden();
    $this->putJson(route('property.settings.profile.update', $property), ['name' => 'Denied'])->assertForbidden();
    $this->getJson(route('property.settings.profile', $other))->assertNotFound();

    $this->post(route('support.access.end'))->assertRedirect(route('admin.dashboard'));
    expect(SupportAccessSession::query()->sole()->ended_at)->not->toBeNull();
    $events = Activity::query()->where('property_id', $property->id)->where('event', 'like', 'support.%')->orderBy('id')->get();
    expect($events->pluck('event')->all())->toBe(['support.started', 'support.view-requested', 'support.ended'])
        ->and($events->pluck('causer_id')->map(intval(...))->unique()->values()->all())->toBe([$admin->id])
        ->and($events->first()->properties->get('note'))->toBe('Verify room setup')
        ->and($events->last()->properties->has('note'))->toBeFalse()
        ->and($events->last()->properties->get('actor_name'))->toBe($admin->name);
    $this->get(route('admin.properties.show', $property))->assertInertia(fn (Assert $page) => $page
        ->where('overview.activity.0.actor', $admin->name)
        ->where('overview.activity.0.staff', $owner->name)
        ->where('overview.activity.0.reason', 'setup_check')
        ->where('overview.activity.1.page', 'Property profile')
        ->missing('overview.activity.2.note')->missing('overview.activity.2.properties')
        ->missing('overview.activity.2.support_session_id'))->assertDontSee('Verify room setup');
    $this->get($profile)->assertNotFound();
});

test('partner support grants stop when the property is reassigned and expire after thirty minutes', function (): void {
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
    $this->getJson(route('property.settings.profile', $property))->assertForbidden();

    $property->forceFill(['partner_id' => $otherPartner->id])->save();
    $this->getJson(route('property.dashboard', $property))->assertForbidden();
    expect(SupportAccessSession::query()->sole()->ended_at)->not->toBeNull();

    $property->forceFill(['partner_id' => $partner->id])->save();
    $this->post(route('support.access.start', $property), $input)->assertRedirect();
    $this->travel(30)->minutes();
    $this->getJson(route('property.dashboard', $property))->assertForbidden();
    expect(SupportAccessSession::query()->whereNull('ended_at')->count())->toBe(0);
});
