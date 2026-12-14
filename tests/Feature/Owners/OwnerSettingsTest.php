<?php

declare(strict_types=1);

use App\Enums\Reservations\BookingSourceType;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Channels\OtaChannel;
use App\Models\Platform\Activity;
use App\Models\Reservations\BookingSource;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\OwnersTestHelper;
use Tests\Support\PropertyTestHelper;

function configUrl(string $code, string $suffix = ''): string
{
    return '/p/'.$code.'/settings/unit-owners/configuration'.$suffix;
}

test('the configuration page shows the defaults: 70 percent, before OTA, amounts hidden', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->get(configUrl($property->code))->assertInertia(fn (Assert $page) => $page
        ->component('settings/unit-owners/configuration')
        ->where('defaultShare', '70.00')
        ->where('revenueBase', 'before_ota')
        ->where('showAmounts', false));
});

test('staff save the amounts switch, the revenue base and the default share, and each change is logged once', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->put(configUrl($property->code), ['show_amounts' => true, 'revenue_base' => 'after_ota', 'default_share_percent' => '62.5'])->assertRedirect();

    $settings = $property->settings()->first();
    expect($settings->unit_owner_show_amounts)->toBeTrue()
        ->and($settings->owner_revenue_base->value)->toBe('after_ota')
        ->and($settings->owner_default_share_percent)->toBe('62.50');

    $before = Activity::query()->count();
    $this->actingAs($staff)->put(configUrl($property->code), ['show_amounts' => true, 'revenue_base' => 'after_ota', 'default_share_percent' => '62.50'])->assertRedirect();
    expect(Activity::query()->count())->toBe($before);
});

test('invalid settings are field errors', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();

    $this->actingAs($staff)->put(configUrl($property->code), ['revenue_base' => 'gross', 'default_share_percent' => '101'])
        ->assertSessionHasErrors(['revenue_base', 'default_share_percent']);
    $this->actingAs($staff)->put(configUrl($property->code), ['default_share_percent' => ['1']])->assertSessionHasErrors('default_share_percent');
});

test('only an OTA source can carry a commission, in range, two decimals', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $ota = BookingSource::factory()->for($property)->create(['type' => BookingSourceType::Ota, 'name' => 'Airbnb', 'ota_channel_id' => OtaChannel::factory()->create()->id]);
    $direct = BookingSource::factory()->for($property)->create(['type' => BookingSourceType::Direct, 'name' => 'Phone']);

    $this->actingAs($staff)->put(configUrl($property->code, '/sources/'.$ota->id), ['ota_commission_percent' => '15.5'])->assertRedirect();
    expect($ota->refresh()->ota_commission_percent)->toBe('15.50');

    $this->actingAs($staff)->put(configUrl($property->code, '/sources/'.$direct->id), ['ota_commission_percent' => '10'])->assertRedirect();
    expect($direct->refresh()->ota_commission_percent)->toBe('0.00');

    foreach (['-1', '100.5', '5.123', 'x'] as $bad) {
        $this->actingAs($staff)->put(configUrl($property->code, '/sources/'.$ota->id), ['ota_commission_percent' => $bad])->assertSessionHasErrors('ota_commission_percent');
    }
});

test('the database refuses a commission on a non-OTA source', function () {
    ['property' => $property] = OwnersTestHelper::world();

    $source = BookingSource::factory()->for($property)->create(['type' => BookingSourceType::Company, 'name' => 'Agent', 'is_system' => true]);

    expect(fn () => DB::table('booking_sources')->where('id', $source->id)->update(['ota_commission_percent' => 5]))
        ->toThrow(QueryException::class);
});

test('a source of another property answers 404 and permission is required', function () {
    ['property' => $property, 'staff' => $staff] = OwnersTestHelper::world();
    $foreign = BookingSource::factory()->for(OwnersTestHelper::world()['property'])->create(['type' => BookingSourceType::Direct, 'name' => 'Foreign']);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);

    $this->actingAs($staff)->put(configUrl($property->code, '/sources/'.$foreign->id), ['ota_commission_percent' => '5'])->assertNotFound();
    $this->actingAs($housekeeper)->put(configUrl($property->code), ['show_amounts' => true])->assertForbidden();
});
