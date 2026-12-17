<?php

declare(strict_types=1);

use App\Actions\Platform\UpdatePlatformSettings;
use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Features\UnitOwners;
use App\Models\Platform\Activity;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Staff\StaffInvitationNotification;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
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
            'owner_name' => 'Aina Rahman',
            'unit_owners' => true,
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

    Notification::assertSentOnDemand(StaffInvitationNotification::class, fn (StaffInvitationNotification $mail) => $mail->toMail($admin)->greeting === 'Hello Aina Rahman,');
    expect(Feature::for($first)->active(UnitOwners::class))->toBeTrue()
        ->and(Feature::for(Property::query()->where('code', 'RH1102')->sole())->active(UnitOwners::class))->toBeFalse();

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

test('property overview scopes active team and owner to this property', function (): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    PropertyTestHelper::addStaff($other);
    $owner = PropertyTestHelper::addStaff($property);
    $day = app(PropertyBusinessDate::class)->date($property);
    foreach ([[$property, 'confirmed', 0], [$property, 'confirmed', -1], [$property, 'checked_in', 0], [$other, 'checked_in', 0], [$other, 'confirmed', 0]] as [$site,$status,$offset]) {
        ReservationUnit::factory()->create(['property_id' => $site->id, 'status' => $status, 'checked_in_at' => $status === 'checked_in' ? now() : null, 'arrival_date' => $day->addDays($offset), 'departure_date' => $day->addDay()]);
    }
    $this->actingAs(adminWithTwoFactor())->get(route('admin.properties.show', $property))
        ->assertInertia(fn (Assert $page) => $page->where('propertyNav.ownerAction', null)->where('overview.team.0.name', $owner->name)->where('overview.team.0.owner', true)
            ->has('overview.team', 1)->where('overview.roomCount', 0)->where('overview.inHouse', 1)->where('overview.upcoming', 1));
    $property->memberships()->update(['deactivated_at' => now()]);
    $this->get(route('admin.properties.show', $property))
        ->assertInertia(fn (Assert $page) => $page->has('overview.team', 0));
    $this->get(route('admin.properties.staff', $property))
        ->assertInertia(fn (Assert $page) => $page->where('propertyNav.ownerAction', 'Invite owner')->where('propertyNav.staffCount', 0)->has('staff', 1)->where('staff.0.name', $owner->name)->where('staff.0.active', false)->missing('staff.0.email'));
});

test('booking mode and assistant settings belong to the selected property', function (): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $this->actingAs(adminWithTwoFactor());
    $page = route('admin.properties.features', $property);
    $update = route('admin.properties.booking-engine-mode.update', $property);
    $this->put($update, ['enabled' => true])->assertRedirect($page);
    foreach (['api-only', 'microsite'] as $mode) {
        $this->put($update, ['mode' => $mode])->assertRedirect($page);
        $this->get($page)->assertInertia(fn (Assert $view) => $view
            ->where('features.bookingEngineMode', $mode)->where('features.bookingEngine', true)
            ->where('assistant.key_configured', false)->where('assistant.connections', 0)
            ->where('doorAutomation', null));
    }
    $this->get(route('admin.properties.features', $other))->assertInertia(fn (Assert $view) => $view->where('features.bookingEngineMode', null));
});

test('saving a feature stays on the feature page for the same property', function (): void {
    $property = PropertyTestHelper::createProperty();
    $page = route('admin.properties.features', $property);
    $this->actingAs(User::factory()->create())->get($page)->assertNotFound();
    $this->actingAs(adminWithTwoFactor());
    foreach ([true, false] as $active) {
        $this->from($page)->post(route('admin.properties.channels.feature', $property), ['active' => $active])
            ->assertRedirect($page);
        $this->get($page)->assertInertia(fn (Assert $page) => $page->component('admin/properties/features')
            ->where('features.channels', $active)->where('propertyNav.channels', $active)
            ->where('propertyNav.code', $property->code)->missing('overview'));
    }
    $this->get(route('admin.properties.show', ['property' => $property, 'tab' => 'features']))->assertRedirect($page);
});

test('admin property sections keep their own destinations and refuse non-admins', function (): void {
    $property = PropertyTestHelper::createProperty();
    $user = User::factory()->create();
    $admin = adminWithTwoFactor();
    $options = route('admin.properties.partner.options', $property);
    $this->actingAs($user)->getJson($options)->assertNotFound();
    $this->actingAs($admin)->getJson($options)->assertOk()->assertJsonStructure(['partners', 'partnerId']);
    foreach (['features', 'staff', 'ota-checklist'] as $name) {
        $url = route('admin.properties.'.$name, $property);
        $this->actingAs($user)->get($url)->assertNotFound();
        $this->actingAs($admin)->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/'.explode('.', $name)[0])
            ->where('propertyNav.code', $property->code)->missing('overview'));
    }
});

test('overview activity is scoped and excludes private event metadata', function (): void {
    $first = Property::factory()->live()->create();
    $other = Property::factory()->live()->create();
    $this->actingAs(adminWithTwoFactor())->post(route('admin.properties.suspend', $first))->assertRedirect();
    $this->post(route('admin.properties.suspend', $other))->assertRedirect();
    $this->post(route('admin.properties.reactivate', $other))->assertRedirect();
    $this->get(route('admin.properties.show', $first))
        ->assertInertia(fn (Assert $page) => $page->where('overview.activity.0.event', 'property.suspended')
            ->missing('overview.activity.0.properties')->missing('overview.activity.0.causer_id'));
});

test('directory pages preserve filters and sort and omit static options on partial visits', function (): void {
    $this->actingAs(adminWithTwoFactor());
    Property::factory()->live()->count(22)->create();
    Property::factory()->create(['status' => PropertyStatus::Suspended]);
    $url = route('admin.properties.index', ['status' => 'live', 'per_page' => 10, 'sort' => 'code']);
    $codes = Property::query()->where('status', 'live')->orderBy('code')->pluck('code');
    $this->get($url.'&page=2', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $this->get($url)->viewData('page')['version'],
        'X-Inertia-Partial-Component' => 'admin/properties/index',
        'X-Inertia-Partial-Data' => 'properties,filters,matchingTotal,statuses',
    ])->assertOk()->assertJsonPath('props.properties.total', 22)
        ->assertJsonPath('props.properties.data.0.code', $codes[10])
        ->assertJsonCount(10, 'props.properties.data')
        ->assertJsonMissingPath('props.partners')->assertJsonMissingPath('props.countryCodes');
    $this->get($url.'&page=999')->assertInertia(fn (Assert $page) => $page
        ->where('properties.current_page', 3)->has('properties.data', 2));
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
    Property::factory()->count(49)->create(['partner_id' => Partner::factory()->active()->create()->id]);
    DB::flushQueryLog();
    $this->get($url.'?page=2')->assertOk();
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

it('changes dorm and e-invoicing access only for the selected property', function (string $slug, string $key): void {
    $property = PropertyTestHelper::createProperty();
    $other = PropertyTestHelper::createProperty();
    $this->actingAs(adminWithTwoFactor());
    $page = route('admin.properties.features', $property);
    $update = route("admin.properties.$slug.feature", $property);
    $this->get($page)->assertInertia(fn (Assert $view) => $view->where("features.$key", false));
    foreach ([true, false] as $enabled) {
        $this->post($update, ['enabled' => $enabled])->assertRedirect($page);
        $this->get($page)->assertInertia(fn (Assert $view) => $view->where("features.$key", $enabled));
        $this->get(route('admin.properties.features', $other))->assertInertia(fn (Assert $view) => $view->where("features.$key", false));
    }
})->with([['dorm-beds', 'dormBeds'], ['e-invoicing', 'eInvoicing']]);
