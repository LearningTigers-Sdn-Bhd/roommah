<?php

declare(strict_types=1);

use App\Enums\Platform\PartnerStatus;
use App\Models\Platform\Partner;
use App\Models\User;
use App\Notifications\Platform\PartnerInvitationNotice;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('a verified partner sees and opens only properties assigned to them', function (): void {
    $partner = Partner::factory()->active()->create();
    $otherPartner = Partner::factory()->active()->create();
    $own = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $direct = PropertyTestHelper::createProperty();
    $own->forceFill(['partner_id' => $partner->id])->save();
    $other->forceFill(['partner_id' => $otherPartner->id])->save();

    $this->actingAs($partner->user)->get(route('dashboard'))->assertRedirect(route('partner.index'));
    $this->get(route('partner.index'))->assertInertia(fn (Assert $page) => $page
        ->component('partner/properties/index')->has('properties.data', 1)->where('properties.data.0.code', $own->code));
    $this->get(route('partner.properties.show', $own->code))->assertOk();
    $this->get(route('partner.properties.show', $other->code))->assertNotFound();
    $this->get(route('partner.properties.show', $direct->code))->assertNotFound();
    $this->get(route('property.dashboard', $own))->assertNotFound();
    $this->get(route('admin.partners.index'))->assertNotFound();
});

test('admin partner assignment preserves the property code and revokes prior partner access', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $former = Partner::factory()->active()->create();
    $next = Partner::factory()->active()->create();
    $property = PropertyTestHelper::createProperty();
    $code = $property->code;
    $property->forceFill(['partner_id' => $former->id])->save();
    $route = route('admin.properties.partner.update', $property);

    $this->actingAs($former->user)->putJson($route, ['partner_id' => $next->id])->assertNotFound();
    $this->actingAs($admin)->put($route, ['partner_id' => $next->id])->assertRedirect();
    expect($property->refresh()->code)->toBe($code);

    $this->actingAs($former->user)->get(route('partner.properties.show', $code))->assertNotFound();
    $this->actingAs($next->user)->get(route('partner.properties.show', $code))->assertOk();
    $this->actingAs($admin)->put($route, ['partner_id' => null])->assertRedirect();
    $this->actingAs($next->user)->get(route('partner.properties.show', $code))->assertNotFound();
});

test('accepting a renewed invitation creates one verified partner and retires its token', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $this->actingAs($admin)->post(route('admin.partners.invite'), ['name' => 'North Partners', 'email' => 'North@partner.test'])->assertRedirect();
    $partner = Partner::query()->sole();
    $this->postJson(route('admin.partners.invite'), ['name' => 'Another Partner', 'email' => 'north@partner.test'])->assertUnprocessable();
    expect($partner->invitation()->sole()->expires_at->equalTo(now()->addHours(72)))->toBeTrue();
    $original = $partner->invitation()->sole()->token_hash;

    $this->post(route('admin.partners.resend', $partner))->assertRedirect();
    expect($partner->invitation()->sole()->token_hash)->not->toBe($original);

    $token = '';
    Notification::assertSentOnDemand(PartnerInvitationNotice::class, function (PartnerInvitationNotice $notice) use (&$token, $partner): bool {
        $valid = hash('sha256', $notice->token) === $partner->invitation()->sole()->token_hash;
        if ($valid) {
            $token = $notice->token;
        }

        return $valid;
    });

    auth()->logout();
    $this->get(route('partner-invitations.show', $token))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $accept = route('partner-invitations.accept', $token);
    $fields = ['name' => 'Partner Operator', 'password' => 'Partner-password-test-2026', 'password_confirmation' => 'Partner-password-test-2026'];
    $this->post($accept, $fields)->assertRedirect(route('partner.index'));
    expect($partner->refresh()->status)->toBe(PartnerStatus::Active)
        ->and($partner->user?->hasVerifiedEmail())->toBeTrue()
        ->and($partner->user?->email)->toBe('north@partner.test');

    auth()->logout();
    $this->postJson($accept, $fields)->assertUnprocessable();
});

test('refused partner passwords use up submissions, not page views', function (): void {
    $token = Str::random(64);
    Partner::factory()->create()->invitation()->create([
        'email' => 'north@partner.test',
        'invited_by' => User::factory()->admin()->create()->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDay(),
    ]);
    $page = route('partner-invitations.show', $token);
    $fields = ['name' => 'Partner Operator', 'password' => 'Partner-password-test-2026', 'password_confirmation' => 'different'];

    foreach (range(1, 6) as $attempt) {
        $this->from($page)->post(route('partner-invitations.accept', $token), $fields)->assertRedirect($page);
        $this->get($page)->assertOk();
    }

    $this->post(route('partner-invitations.accept', $token), $fields)->assertTooManyRequests();
});

test('suspending a partner ends their web access while keeping properties assigned', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $partner = Partner::factory()->active()->create();
    $property = PropertyTestHelper::createProperty(live: true);
    $property->forceFill(['partner_id' => $partner->id])->save();

    $this->actingAs($admin)->put(route('admin.partners.status', ['partner' => $partner, 'status' => 'suspended']))->assertRedirect();
    $this->actingAs($partner->user)->get(route('partner.index'))->assertRedirect(route('login'));
    expect($property->refresh()->partner_id)->toBe($partner->id);
    $this->actingAs($admin)->put(route('admin.partners.status', ['partner' => $partner, 'status' => 'active']))->assertRedirect();
    $this->actingAs($partner->user()->sole())->get(route('partner.index'))->assertOk();
});

test('expired partner invitations can be renewed and revoked invitations cannot be accepted', function (): void {
    Notification::fake();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $this->actingAs($admin)->post(route('admin.partners.invite'), ['name' => 'North Partners', 'email' => 'north@partner.test'])->assertRedirect();
    $partner = Partner::query()->sole();

    $token = '';
    Notification::assertSentOnDemand(PartnerInvitationNotice::class, function (PartnerInvitationNotice $notice) use (&$token): bool {
        $token = $notice->token;

        return true;
    });

    $this->travel(72)->hours();
    auth()->logout();
    $this->get(route('partner-invitations.show', $token))->assertInertia(fn (Assert $page) => $page->component('auth/partner-invitation-unavailable'));

    $this->actingAs($admin)->post(route('admin.partners.resend', $partner))->assertRedirect();
    expect($partner->invitation()->sole()->expires_at->isFuture())->toBeTrue();
    $this->put(route('admin.partners.status', ['partner' => $partner, 'status' => 'revoked']))->assertRedirect();
    expect($partner->refresh()->status)->toBe(PartnerStatus::Revoked)->and($partner->invitation()->sole()->closed_at)->not->toBeNull();
    $this->postJson(route('admin.partners.resend', $partner))->assertUnprocessable();
});

test('a malformed partner id answers 404 instead of a server error', function (string $id): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->postJson('/admin/partners/'.$id.'/resend')->assertNotFound();
    $this->putJson('/admin/partners/'.$id.'/status/active')->assertNotFound();
})->with(['abc', '99999999999999999999', '1e99999999']);

test('the partner directory searches literally, filters by status and counts before the filter', function (): void {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    Partner::factory()->active()->create(['name' => 'Alpha 100% Travel']);
    Partner::factory()->active()->create(['name' => 'Alpha Stays']);
    Partner::factory()->active()->create(['name' => 'Beta Tours', 'status' => PartnerStatus::Suspended]);

    $this->actingAs($admin)->get(route('admin.partners.index', ['status' => 'suspended']))->assertInertia(fn (Assert $page) => $page
        ->has('partners.data', 1)->where('partners.data.0.name', 'Beta Tours')
        ->where('counts.active', 2)->where('counts.suspended', 1));
    $this->get(route('admin.partners.index', ['search' => '100%']))->assertInertia(fn (Assert $page) => $page
        ->has('partners.data', 1)->where('counts.active', 1)->missing('counts.suspended'));
    $this->getJson(route('admin.partners.index', ['status' => 'nope']))->assertUnprocessable();
});

test('the partner directory accepts only the offered page sizes', function (): void {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    $this->get(route('admin.partners.index', ['per_page' => 10]))->assertInertia(fn (Assert $page) => $page->where('partners.per_page', 10));
    $this->get(route('admin.partners.index', ['per_page' => 5000]))->assertInertia(fn (Assert $page) => $page->where('partners.per_page', 25));
});
