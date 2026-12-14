<?php

declare(strict_types=1);

use App\Actions\Portal\AcceptCompanyLink;
use App\Actions\Portal\SetCompanyPortalLogin;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyUserStatus;
use App\Enums\Portal\PortalLoginOutcome;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\User;
use App\Notifications\Portal\CompanyLinkInvitation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\AuditRace;
use Tests\Support\CityLedgerTestHelper;
use Tests\Support\PortalTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->company = CityLedgerTestHelper::company($this->property);
    $this->user = PortalTestHelper::companyUser($this->property, $this->company);
});

test('a company login lands on the portal after signing in', function (): void {
    $this->post('/login', [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertRedirect(route('portal.dashboard'));

    $this->get(route('portal.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('portal/dashboard'));
});

test('a staff account cannot open the portal and a company login cannot open a property it is not linked to', function (): void {
    $staff = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Owner);
    $other = PropertyTestHelper::createProperty(live: true);

    $this->actingAs($staff)->get(route('portal.dashboard'))->assertForbidden();
    $this->actingAs($this->user)->get(route('portal.property', ['property' => $other]))->assertNotFound();
});

test('a revoked or suspended link loses portal access but keeps its records', function (): void {
    CompanyUser::query()->where('user_id', $this->user->id)->update(['status' => CompanyUserStatus::Revoked, 'revoked_at' => now()]);

    $this->actingAs($this->user)
        ->get(route('portal.property', ['property' => $this->property]))
        ->assertNotFound();

    $this->actingAs($this->user)
        ->get(route('portal.dashboard'))
        ->assertOk();
});

test('setting the portal login invites an existing company user once and revokes it when cleared', function (): void {
    $owner = CityLedgerTestHelper::owner($this->property);
    $existing = User::factory()->create(['is_company_user' => true, 'email_verified_at' => now()]);
    $action = app(SetCompanyPortalLogin::class);

    expect($action($owner, $this->company, $existing->email))->toBe(PortalLoginOutcome::Invited);

    $link = CompanyUser::query()->where('company_id', $this->company->id)->where('status', CompanyUserStatus::Pending->value)->sole();
    expect($link->user_id)->toBe($existing->id)
        ->and($link->token_hash)->not->toBeNull()
        ->and($link->expires_at->isFuture())->toBeTrue();

    expect($action($owner, $this->company->refresh(), null))->toBe(PortalLoginOutcome::Removed);
    expect($link->refresh()->status)->toBe(CompanyUserStatus::Revoked);
});

test('a refused login leaves the existing cancellation cutoff untouched', function (): void {
    $owner = CityLedgerTestHelper::owner($this->property);
    $this->company->update(['portal_cancel_cutoff_days' => 10]);
    $this->actingAs($owner)->put(route('finance.city-ledger.companies.portal.update', [
        'property' => $this->property, 'company' => $this->company,
    ]), ['portal_email' => $owner->email, 'portal_cancel_cutoff_days' => 1])->assertSessionHasErrors('portal_email');

    expect($this->company->refresh()->portal_cancel_cutoff_days)->toBe(10);
});

test('a staff email cannot become a portal login', function (): void {
    $owner = CityLedgerTestHelper::owner($this->property);

    expect(app(SetCompanyPortalLogin::class)($owner, $this->company, $owner->email))
        ->toBe(PortalLoginOutcome::Refused);
});

test('an invited company sets a password through the emailed link, once', function (): void {
    Notification::fake();
    $owner = CityLedgerTestHelper::owner($this->property);
    $company = CityLedgerTestHelper::company($this->property);
    app(SetCompanyPortalLogin::class)($owner, $company, 'agent@example.test');
    $user = User::query()->where('email', 'agent@example.test')->sole();
    $token = '';
    Notification::assertSentTo($user, CompanyLinkInvitation::class, function (CompanyLinkInvitation $mail) use (&$token): bool {
        $token = $mail->token;

        return true;
    });
    $accept = route('portal.invitations.accept', ['token' => $token]);

    $this->get(route('portal.invitations.show', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('portal/invitations/show')->where('needsPassword', true));
    $this->post($accept)->assertSessionHasErrors('invitation');
    $this->post($accept, ['password' => 'a-long-Secret-99', 'password_confirmation' => 'a-long-Secret-99'])
        ->assertRedirect(route('portal.dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(Hash::check('a-long-Secret-99', $user->refresh()->password))->toBeTrue();
    $this->post($accept, ['password' => 'another-Secret-99', 'password_confirmation' => 'another-Secret-99'])
        ->assertSessionHasErrors('invitation');
});

test('a token never replaces the password of a login that already accepted one', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    $pending = PortalTestHelper::pendingLink($other, CityLedgerTestHelper::company($other), $this->user);
    $token = 'token-'.$this->user->id;

    $this->post(route('portal.invitations.accept', ['token' => $token]), ['password' => 'a-long-Secret-99', 'password_confirmation' => 'a-long-Secret-99'])
        ->assertRedirect(route('login'));
    expect($pending->refresh()->status)->toBe(CompanyUserStatus::Pending);

    $this->actingAs($this->user)->post(route('portal.invitations.accept', ['token' => $token]))
        ->assertRedirect(route('portal.dashboard'));
    expect($pending->refresh()->status)->toBe(CompanyUserStatus::Active)
        ->and(Hash::check('password', $this->user->refresh()->password))->toBeTrue();
});

test('an expired link is refused and a declined link is revoked', function (): void {
    $company = CityLedgerTestHelper::company($this->property);
    $pending = PortalTestHelper::pendingLink($this->property, $company);
    $token = 'token-'.$pending->user_id;

    $this->travel(CompanyUser::INVITATION_HOURS + 1)->hours();
    $this->get(route('portal.invitations.show', ['token' => $token]))
        ->assertInertia(fn ($page) => $page->component('portal/invitations/unavailable'));
    $this->post(route('portal.invitations.decline', ['token' => $token]))->assertSessionHasErrors('invitation');

    $this->travel(-(CompanyUser::INVITATION_HOURS + 1))->hours();
    $this->post(route('portal.invitations.decline', ['token' => $token]))->assertRedirect();
    expect($pending->refresh()->status)->toBe(CompanyUserStatus::Revoked);
});

test('adding a company can invite its portal login and a refused email saves nothing', function (): void {
    Notification::fake();
    $owner = CityLedgerTestHelper::owner($this->property);
    $form = [
        'name' => 'Portal Travel', 'type' => 'travel_agent', 'direct_bill_enabled' => true,
        'pays_collected_taxes' => false, 'payment_schedule_enabled' => false,
    ];
    $route = route('finance.city-ledger.companies.store', ['property' => $this->property]);

    $this->actingAs($owner)->post($route, [...$form, 'portal_email' => $owner->email])->assertSessionHasErrors('portal_email');
    expect(Company::query()->where('name', 'Portal Travel')->exists())->toBeFalse();

    $this->actingAs($owner)->post($route, [...$form, 'portal_email' => 'bookings@portal-travel.test'])->assertRedirect();
    $company = Company::query()->where('name', 'Portal Travel')->sole();
    expect(CompanyUser::query()->where('company_id', $company->id)->sole()->status)->toBe(CompanyUserStatus::Pending);
});

test('only one simultaneous first invitation can set the password of a shared login', function (): void {
    AuditRace::isolated(function (): void {
        $user = User::factory()->create(['is_company_user' => true]);
        $ids = [];
        foreach ([0, 1] as $index) {
            $property = PropertyTestHelper::createProperty(live: true);
            $link = PortalTestHelper::pendingLink($property, CityLedgerTestHelper::company($property), $user);
            $link->forceFill(['token_hash' => hash('sha256', 'invite-'.$index)])->save();
            $ids[] = $link->id;
        }

        $results = AuditRace::run(static function (int $index) use ($ids): string {
            $link = CompanyUser::query()->findOrFail($ids[$index]);

            return app(AcceptCompanyLink::class)($link, 'invite-'.$index, null, 'new-password-'.$index) ?? 'accepted';
        }, atTransaction: true);

        expect($results)->toEqualCanonicalizing(['accepted', 'sign_in_required'])
            ->and(CompanyUser::query()->whereNotNull('accepted_at')->count())->toBe(1)
            ->and(Hash::check('new-password-'.array_search('accepted', $results, true), $user->refresh()->password))->toBeTrue();
    });
})->group('concurrency');

test('a suspended company keeps historical read access', function (): void {
    $this->company->update(['status' => CompanyStatus::Suspended]);

    $this->actingAs($this->user)
        ->get(route('portal.bookings.index', ['property' => $this->property]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canBook', false));
});
