<?php

declare(strict_types=1);

use App\Actions\Channels\RemoveChannelRatePlan;
use App\Actions\Rates\ArchiveRatePlan;
use App\Actions\Rates\SyncRatePlanRoomTypes;
use App\Actions\Rooms\ArchiveRoomType;
use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Staff\DefaultRoleEnum;
use App\Exceptions\ActionRefused;
use App\Features\ChannelManager;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelOtaMapping;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\OtaChannel;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

function channelOwner(Property $property): User
{
    return PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
}

test('a rate plan, a room type or a pair on the channel manager cannot be archived or unlinked', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $owner = channelOwner($property);
    $second = RatePlan::factory()->for($property)->create(['name' => 'Second']);
    $second->roomTypes()->attach($roomType);

    expect(fn () => app(ArchiveRatePlan::class)($owner, $plan))
        ->toThrow(ActionRefused::class, 'is on the channel manager');
    expect(fn () => app(ArchiveRoomType::class)($property, $owner, $roomType))
        ->toThrow(ActionRefused::class, 'is on the channel manager');
    expect(fn () => app(SyncRatePlanRoomTypes::class)($owner, $plan, []))
        ->toThrow(ActionRefused::class, 'is on the channel manager');

    expect($plan->refresh()->archived_at)->toBeNull()
        ->and($roomType->refresh()->archived_at)->toBeNull();
});

test('an item that is not on the channel manager archives as usual', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $owner = channelOwner($property);
    $second = RatePlan::factory()->for($property)->create(['name' => 'Second']);
    $second->roomTypes()->attach($roomType);

    app(ArchiveRatePlan::class)($owner, $plan);
    app(ArchiveRoomType::class)($property, $owner, $roomType);

    expect($plan->refresh()->archived_at)->not->toBeNull()
        ->and($roomType->refresh()->archived_at)->not->toBeNull();
});

test('a rate plan that an OTA maps is not removed and opens a removal blocked alert', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    $mapping = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $ota = OtaChannel::factory()->create();
    $connection = ChannelConnection::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $ota->id,
    ]);
    ChannelOtaMapping::factory()->create([
        'channel_connection_id' => $connection->id,
        'channel_rate_plan_mapping_id' => $mapping->id,
        'occupancy' => 2,
        'ota_room_code' => 'room',
        'ota_rate_code' => 'rate',
    ]);

    $result = app(RemoveChannelRatePlan::class)(User::factory()->admin()->create(), $mapping);

    expect($result->ok)->toBeFalse()
        ->and(ChannelRatePlanMapping::query()->whereKey($mapping->id)->exists())->toBeTrue()
        ->and($channelProperty->alerts()->where('event', ChannelAlertEvent::RemovalBlocked->value)->exists())->toBeTrue();
});

test('a Channex refusal keeps the mapping and records the reason, and a successful removal forgets it', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    $mapping = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $attempts = 0;

    Http::fake(function (Request $request) use (&$attempts): mixed {
        if (str_contains($request->url(), 'rate_plans/')) {
            $attempts++;

            return $attempts === 1
                ? Http::response(['errors' => ['details' => ['channel' => ['is mapped on Agoda']]]], 409)
                : Http::response(['data' => ['id' => 'rp', 'relationships' => ['property' => ['data' => ['id' => 'prop-1']]]]]);
        }

        return Http::response(['data' => []]);
    });

    $admin = User::factory()->admin()->withTwoFactor()->create();
    $refused = app(RemoveChannelRatePlan::class)($admin, $mapping);

    expect($refused->ok)->toBeFalse()
        ->and(ChannelRatePlanMapping::query()->whereKey($mapping->id)->exists())->toBeTrue();

    $removed = app(RemoveChannelRatePlan::class)($admin, $mapping);

    expect($removed->ok)->toBeTrue($removed->message)
        ->and(ChannelRatePlanMapping::query()->whereKey($mapping->id)->exists())->toBeFalse();
});

test('a mapping of another property answers 404 on the removal route', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    $connection = ChannelConnection::factory()->create(['channel_property_id' => $channelProperty->id]);
    [$otherProperty, $otherRoomType, $otherPlan] = ChannelTestHelper::sellableProperty();
    $otherMapping = ChannelTestHelper::mapPair(ChannelTestHelper::synced($otherProperty), $otherRoomType, $otherPlan);
    Feature::for($property)->activate(ChannelManager::class);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.properties.channels.rate-plans.remove', [
            'property' => $property->code,
            'connection' => $connection->id,
            'ratePlanMapping' => $otherMapping->id,
        ]))
        ->assertNotFound();
});
