<?php

declare(strict_types=1);

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Channels\OtaChannel;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\PropertyTestHelper;

function otaCatalogueFixture(): OtaChannel
{
    OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda', 'channex_code' => 'Agoda', 'sort_order' => 1]);
    OtaChannel::factory()->create(['code' => 'airbnb', 'name' => 'Airbnb', 'channex_code' => 'AirBNB', 'sort_order' => 2]);

    return OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'sort_order' => 3, 'is_other' => true]);
}

test('admin lists, creates, renames, toggles, and reorders ota channels while non-admins and missing 2fa are denied', function () {
    $other = otaCatalogueFixture();
    OtaChannel::factory()->create(['code' => 'expedia', 'name' => 'Expedia', 'is_active' => false, 'sort_order' => 4]);

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $adminNo2fa = User::factory()->admin()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($owner)->get(route('admin.channels.index'))->assertNotFound();

    $this->actingAs($admin)
        ->get(route('admin.channels.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/channels/index')
            ->has('channels', 4)
            ->where('channels.0.code', 'agoda')
            ->where('channels.2.isOther', true)
            ->where('channels.3.isActive', false));

    // Mutating route requires 2FA on admin.
    $this->actingAs($adminNo2fa)
        ->post(route('admin.channels.store'), ['name' => 'Trip.com'])
        ->assertRedirect();
    expect(OtaChannel::query()->where('code', 'trip_com')->exists())->toBeFalse();

    // Valid creation.
    $this->actingAs($admin)
        ->post(route('admin.channels.store'), ['name' => '  Trip.com  ', 'channex_code' => 'TripCom'])
        ->assertRedirect(route('admin.channels.index'));

    $trip = OtaChannel::query()->where('code', 'trip_com')->firstOrFail();
    expect($trip->name)->toBe('Trip.com')
        ->and($trip->channex_code)->toBe('TripCom')
        ->and($trip->sort_order)->toBe(5)
        ->and(Activity::query()->where('event', 'ota_channel.created')->count())->toBe(1);

    // Duplicate & malformed names refused.
    $this->actingAs($admin)->post(route('admin.channels.store'), ['name' => 'Agoda'])->assertSessionHasErrors('name');
    $this->actingAs($admin)->post(route('admin.channels.store'), ['name' => '!!!'])->assertSessionHasErrors('name');
    $this->actingAs($admin)->post(route('admin.channels.store'), ['name' => 'AGODA!'])->assertRedirect(route('admin.channels.index'));
    expect(OtaChannel::query()->count())->toBe(5);

    // Rename & toggle active; locked Other row refuses both.
    $this->actingAs($admin)
        ->put(route('admin.channels.update', $trip), ['name' => 'Trip Partners', 'channex_code' => 'TripCom'])
        ->assertRedirect(route('admin.channels.index'));
    expect($trip->refresh()->name)->toBe('Trip Partners')->and($trip->code)->toBe('trip_com');

    $this->actingAs($admin)
        ->put(route('admin.channels.update', $other), ['name' => 'Custom'])
        ->assertRedirect(route('admin.channels.index'));
    expect($other->refresh()->name)->toBe('Other');

    $this->actingAs($admin)
        ->put(route('admin.channels.active.update', $trip), ['active' => false])
        ->assertRedirect(route('admin.channels.index'));
    expect($trip->refresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->put(route('admin.channels.active.update', $other), ['active' => false])
        ->assertRedirect(route('admin.channels.index'));
    expect($other->refresh()->is_active)->toBeTrue();

    // Reorder refuses partial/mismatched ids and accepts complete ordered list.
    $ids = OtaChannel::query()->ordered()->pluck('id')->all();
    $this->actingAs($admin)
        ->put(route('admin.channels.reorder'), ['order' => array_slice($ids, 0, 2)])
        ->assertRedirect(route('admin.channels.index'));

    $reversed = array_reverse($ids);
    $this->actingAs($admin)
        ->put(route('admin.channels.reorder'), ['order' => $reversed])
        ->assertRedirect(route('admin.channels.index'));
    expect(OtaChannel::query()->ordered()->pluck('id')->all())->toBe($reversed);
});
