<?php

declare(strict_types=1);

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Enums\Staff\PermissionEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

test('middleware order enforces signed in, then property access 404, then permission 403', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $outsider = User::factory()->create();
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    // 1. Guest redirects to login even on unknown property code.
    $this->get('/p/RH9999/settings/profile')->assertRedirect(route('login'));
    $this->get(route('property.settings.profile', $property))->assertRedirect(route('login'));

    // 2. Signed-in non-member gets 404.
    $this->actingAs($outsider)
        ->get(route('property.settings.profile', $property))
        ->assertNotFound();

    // 3. Member without permission gets 403.
    $this->actingAs($frontDesk)
        ->get(route('property.settings.profile', $property))
        ->assertForbidden();
});

test('platform admins get 404 on /p/ routes without a membership', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->get(route('property.dashboard', $property))
        ->assertNotFound();
});

test('deactivated membership gets 404 on property routes', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    PropertyMembership::query()
        ->where('property_id', $property->id)
        ->where('user_id', $owner->id)
        ->update(['deactivated_at' => now()]);

    $this->actingAs($owner)
        ->get(route('property.dashboard', $property))
        ->assertNotFound();
});

test('suspended property redirects to suspended page without loop and returns 403 for JSON', function () {
    $property = PropertyTestHelper::createProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $property->forceFill([
        'status' => PropertyStatus::Suspended,
        'suspended_from_status' => PropertyStatus::Onboarding,
        'suspended_at' => now(),
    ])->save();

    $this->actingAs($owner)
        ->get(route('property.settings.profile', $property))
        ->assertRedirect(route('property.suspended', $property));

    // Suspended page does not redirect to itself.
    $this->actingAs($owner)
        ->get(route('property.suspended', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('property/suspended'));

    // JSON gets 403.
    $this->actingAs($owner)
        ->getJson(route('property.settings.profile', $property))
        ->assertForbidden();
});

test('not-live property redirects live routes to not-live page and returns 403 for JSON', function () {
    $property = PropertyTestHelper::createProperty(live: false);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $this->actingAs($owner)
        ->get(route('property.dashboard', $property))
        ->assertRedirect(route('property.not-live', $property));

    $this->actingAs($owner)
        ->get(route('property.not-live', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('property/not-live'));

    $this->actingAs($owner)
        ->getJson(route('property.dashboard', $property))
        ->assertForbidden();

    // Live property visiting not-live redirects to dashboard.
    $live = PropertyTestHelper::createProperty(live: true);
    $liveOwner = PropertyTestHelper::addStaff($live, DefaultRoleEnum::Owner);

    $this->actingAs($liveOwner)
        ->get(route('property.not-live', $live))
        ->assertRedirect(route('property.dashboard', $live));
});

test('roles at property A grant nothing at property B in the same session', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::FrontDesk, $user);

    // Owner on A can access settings and roles.
    $this->actingAs($user)
        ->get(route('property.settings.profile', $propertyA))
        ->assertOk();

    // Switching immediately to B in the same process/session must clear cached roles/permissions.
    $this->actingAs($user)
        ->get(route('property.settings.profile', $propertyB))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('property.settings.roles.index', $propertyB))
        ->assertForbidden();
});

test('pennant scope resolves to the property in the URL', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner, $user);

    Feature::for($propertyA)->activate('beta-flag');

    $this->actingAs($user)->get(route('property.dashboard', $propertyA))->assertOk();
    expect(Feature::active('beta-flag'))->toBeTrue();

    $this->actingAs($user)->get(route('property.dashboard', $propertyB))->assertOk();
    expect(Feature::active('beta-flag'))->toBeFalse();
});

test('inertia shares auth.user with 5 fields plus property context Data classes', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);
    $user = PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::FrontDesk, $user);

    $response = $this->actingAs($user)
        ->get(route('property.dashboard', $propertyA))
        ->assertOk();

    $expectedPermissions = array_map(static fn (PermissionEnum $p): string => $p->value, PermissionEnum::cases());
    sort($expectedPermissions);

    $response->assertInertia(fn (Assert $page) => $page
        ->where('currentProperty.code', $propertyA->code)
        ->where('currentProperty.name', $propertyA->name)
        ->where('propertyPermissions.permissions', $expectedPermissions)
        ->has('accessibleProperties', 2)
        ->where('auth.user', function (mixed $authUser): bool {
            $keys = array_keys(is_array($authUser) ? $authUser : $authUser->toArray());
            sort($keys);

            return $keys === ['avatar', 'email', 'email_verified_at', 'id', 'name'];
        }),
    );
});

test('staff pages share the open business date and the property time zone', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->settings->update(['time_zone' => 'Asia/Kuala_Lumpur']);
    BusinessDate::factory()->for($property)->create([
        'date' => '2026-10-12',
        'status' => BusinessDateStatus::Open,
    ]);
    $user = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $this->actingAs($user)
        ->get(route('property.dashboard', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('businessDate', '2026-10-12')
            ->where('propertyTimeZone', 'Asia/Kuala_Lumpur'));
});

test('before the first audit the shared business date is the property calendar date', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->settings->update(['time_zone' => 'Asia/Kuala_Lumpur']);
    $user = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    // 17:00 UTC is already the next day in Kuala Lumpur.
    $this->travelTo(CarbonImmutable::parse('2026-10-14 17:00', 'UTC'));

    $this->actingAs($user)
        ->get(route('property.dashboard', $property))
        ->assertInertia(fn (Assert $page) => $page->where('businessDate', '2026-10-15'));
});

test('pages without a property share no business date', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('businessDate', null)
            ->where('propertyTimeZone', null));
});
