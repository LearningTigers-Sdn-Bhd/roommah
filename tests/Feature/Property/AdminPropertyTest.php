<?php

declare(strict_types=1);

use App\Actions\Platform\UpdatePlatformSettings;
use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\Platform\Activity;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

function adminWithTwoFactor(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

test('guests are redirected and non-admins receive 404 on admin property routes', function () {
    $property = Property::factory()->create();
    $user = User::factory()->create();

    $this->get(route('admin.properties.index'))->assertRedirect(route('login'));
    $this->actingAs($user)->get(route('admin.properties.index'))->assertNotFound();
    $this->actingAs($user)->post(route('admin.properties.store'), [
        'name' => 'Test',
        'type' => 'hotel',
        'owner_email' => 'owner@example.com',
    ])->assertNotFound();
    $this->actingAs($user)->get(route('admin.properties.show', $property))->assertNotFound();
    $this->actingAs($user)->post(route('admin.properties.suspend', $property))->assertNotFound();
    $this->actingAs($user)->post(route('admin.properties.reactivate', $property))->assertNotFound();
});

test('admin writes require two-factor authentication', function () {
    config()->set('platform.require_admin_2fa', true);
    $admin = User::factory()->admin()->create();
    $property = Property::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.properties.store'), [
            'name' => 'Bay Hotel',
            'type' => 'hotel',
            'owner_email' => 'owner@bayhotel.test',
        ])
        ->assertRedirect(route('admin.dashboard'));

    $this->actingAs($admin)
        ->post(route('admin.properties.suspend', $property))
        ->assertRedirect(route('admin.dashboard'));

    $suspended = Property::factory()->suspended()->create();

    $this->actingAs($admin)
        ->post(route('admin.properties.reactivate', $suspended))
        ->assertRedirect(route('admin.dashboard'));
});

test('admin creates properties with sequential RH codes from 1101, seeds defaults, and invites owner', function () {
    Notification::fake();
    $admin = adminWithTwoFactor();

    $this->actingAs($admin)
        ->post(route('admin.properties.store'), [
            'name' => 'Sandbay Resort',
            'type' => PropertyType::Resort->value,
            'owner_email' => 'Owner@Sandbay.Test',
        ])
        ->assertRedirect(route('admin.properties.show', ['property' => 'RH1101']));

    $this->actingAs($admin)
        ->post(route('admin.properties.store'), [
            'name' => 'City Lodge',
            'type' => PropertyType::Hotel->value,
            'owner_email' => 'owner@citylodge.test',
        ])
        ->assertRedirect(route('admin.properties.show', ['property' => 'RH1102']));

    $first = Property::query()->where('code', 'RH1101')->with(['settings', 'ageGroups'])->firstOrFail();

    expect($first->status)->toBe(PropertyStatus::Onboarding)
        ->and($first->country_code)->toBe('MY')
        ->and($first->settings?->currency)->toBe('MYR')
        ->and($first->settings?->time_zone)->toBe('Asia/Kuala_Lumpur')
        ->and($first->ageGroups->pluck('label')->all())->toBe(['Infant', 'Child']);

    $invitation = StaffInvitation::query()->where('property_id', $first->id)->first();
    expect($invitation)->not->toBeNull()
        ->and($invitation?->email)->toBe('owner@sandbay.test');

    Notification::assertSentOnDemand(StaffInvitationNotification::class);

    $activity = Activity::query()->where('event', 'property.created')->where('property_id', $first->id)->first();

    expect($activity)->not->toBeNull()
        ->and($activity?->subject_type)->toBe('property')
        ->and($activity?->causer_type)->toBe('user');
});

test('admin property show resolves lowercase property code', function () {
    $admin = adminWithTwoFactor();
    $property = Property::factory()->create(['code' => 'RH2201', 'name' => 'Harbour Inn']);

    $this->actingAs($admin)
        ->get('/admin/properties/rh2201')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/show')
            ->where('property.code', 'RH2201')
            ->where('property.name', 'Harbour Inn')
            ->has('features.bookingEngine')
            ->has('features.transportationModes')
            ->where('partnerId', null)
            ->has('partners'),
        );
});

test('admin property directory search escapes wildcards literally (SEC-15)', function () {
    $admin = adminWithTwoFactor();
    Property::factory()->create(['code' => 'RH3001', 'name' => '100% Pure Resort', 'city' => 'Kuching']);
    Property::factory()->create(['code' => 'RH3002', 'name' => 'Normal Hotel', 'city' => 'Penang']);
    Property::factory()->create(['code' => 'RH3003', 'name' => 'Under_Score Inn', 'city' => 'Ipoh']);

    $this->actingAs($admin)
        ->get(route('admin.properties.index', ['search' => '100%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('properties.data', 1)
            ->where('properties.data.0.code', 'RH3001'),
        );

    $this->actingAs($admin)
        ->get(route('admin.properties.index', ['search' => '_Score']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('properties.data', 1)
            ->where('properties.data.0.code', 'RH3003'),
        );

    $this->actingAs($admin)
        ->get(route('admin.properties.index', ['search' => 'rh3002']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('properties.data', 1)
            ->where('properties.data.0.code', 'RH3002'),
        );
});

test('status counts cover all pages while respecting search, partner and type filters', function (): void {
    $partner = Partner::factory()->active()->create();
    $attributes = ['partner_id' => $partner->id, 'city' => 'Ipoh'];
    Property::factory()->live()->count(26)->create($attributes);
    Property::factory()->create($attributes);
    Property::factory()->live()->create($attributes + ['type' => PropertyType::Resort]);
    Property::factory()->live()->create(['partner_id' => $partner->id, 'city' => 'Kuching']);
    $direct = Property::factory()->live()->create(['city' => 'Ipoh']);
    $this->actingAs(adminWithTwoFactor());
    $this->get(route('admin.properties.index', ['search' => 'Ipoh', 'partner' => $partner->id, 'type' => 'hotel', 'status' => 'live', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('matchingTotal', 27)->where('properties.total', 26)
            ->has('properties.data', 1)->where('properties.data.0.partner_name', $partner->name)
            ->where('statuses.0.count', 26)->where('statuses.1.count', 0)->where('statuses.2.count', 1)
            ->where('statuses.3.count', 0)->where('partners.0.name', $partner->name));
    $this->get(route('admin.properties.index', ['partner' => 'direct']))
        ->assertInertia(fn (Assert $page) => $page->where('matchingTotal', 1)->where('properties.data.0.code', $direct->code)
            ->where('properties.data.0.partner_name', null));
    $this->getJson(route('admin.properties.index', ['partner' => 'invalid']))->assertJsonValidationErrors('partner');
});

test('directory lists only active owners on their own properties and sorts the full result', function (): void {
    $first = PropertyTestHelper::createProperty();
    $second = PropertyTestHelper::createProperty();
    $first->update(['name' => 'Alpine Hotel']);
    $second->update(['name' => 'Bay Hotel']);
    $former = PropertyTestHelper::addStaff($first);
    $first->memberships()->where('user_id', $former->id)->update(['deactivated_at' => now()]);
    $owner = PropertyTestHelper::addStaff($second);
    $this->actingAs(adminWithTwoFactor())->get(route('admin.properties.index', ['sort' => 'name']))
        ->assertInertia(fn (Assert $page) => $page->where('properties.data.0.code', $first->code)
            ->where('properties.data.0.owner_name', null)->where('properties.data.1.owner_name', $owner->name)
            ->missing('properties.data.1.email'));
    $this->get(route('admin.properties.index', ['sort' => '-name']))
        ->assertInertia(fn (Assert $page) => $page->where('properties.data.0.code', $second->code));
});

test('property directory query count is independent of the number of rows', function (): void {
    $this->actingAs(adminWithTwoFactor());
    PropertyTestHelper::addStaff(PropertyTestHelper::createProperty());
    $url = route('admin.properties.index');
    $this->get($url)->assertOk();
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    $baseline = count(DB::getQueryLog());
    Property::factory()->count(24)->create(['partner_id' => Partner::factory()->active()->create()->id]);
    DB::flushQueryLog();
    $this->get($url)->assertOk();
    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual($baseline);
    DB::disableQueryLog();
});

test('admin can suspend and reactivate a property restoring its prior status', function () {
    $admin = adminWithTwoFactor();
    $live = Property::factory()->live()->create();

    $this->actingAs($admin)
        ->post(route('admin.properties.suspend', $live))
        ->assertRedirect(route('admin.properties.show', $live));

    $live->refresh();
    expect($live->status)->toBe(PropertyStatus::Suspended)
        ->and($live->suspended_from_status)->toBe(PropertyStatus::Live)
        ->and($live->suspended_at)->not->toBeNull();

    $this->actingAs($admin)
        ->post(route('admin.properties.reactivate', $live))
        ->assertRedirect(route('admin.properties.show', $live));

    $live->refresh();
    expect($live->status)->toBe(PropertyStatus::Live)
        ->and($live->suspended_from_status)->toBeNull()
        ->and($live->suspended_at)->toBeNull();

    expect(Activity::query()->where('property_id', $live->id)->where('event', 'property.suspended')->exists())->toBeTrue()
        ->and(Activity::query()->where('property_id', $live->id)->where('event', 'property.reactivated')->exists())->toBeTrue();
});

test('updating platform settings records an activity log entry', function () {
    $admin = adminWithTwoFactor();
    $this->actingAs($admin);

    app(UpdatePlatformSettings::class)(requireGoLiveApproval: true);

    $activity = Activity::query()->where('event', 'platform.settings.updated')->first();

    expect($activity)->not->toBeNull()
        ->and($activity?->property_id)->toBeNull()
        ->and($activity?->subject_type)->toBe('platform_setting')
        ->and($activity?->properties?->get('changed'))->toBe(['require_go_live_approval']);
});
