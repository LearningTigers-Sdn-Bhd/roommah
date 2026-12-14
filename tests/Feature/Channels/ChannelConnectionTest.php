<?php

declare(strict_types=1);

use App\Actions\Channels\ConnectChannel;
use App\Actions\Channels\SaveChannelMapping;
use App\Actions\Channels\SetChannelUnmappedRatePlan;
use App\Actions\Channels\SyncChannelStructure;
use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Channels\ChannelSellMode;
use App\Enums\Channels\ChannelSupport;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\ChannelManager;
use App\Jobs\Channels\SyncChannelStructureJob;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\OtaChannel;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Channels\ChannelCapability;
use App\Services\Channels\ChannelMappingRows;
use App\Services\Channels\ChannelStructurePreview;
use App\Services\Channels\ChannelSyncProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

function channelAdmin(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

function channelStaff(Property $property): User
{
    return PropertyTestHelper::addStaff($property, DefaultRoleEnum::Manager);
}

function channexFake(callable $extra): void
{
    Http::fake(function (Request $request) use ($extra) {
        $path = parse_url($request->url(), PHP_URL_PATH) ?? '';

        if ($request->method() === 'GET' && str_ends_with($path, '/rate_plans')) {
            return Http::response(['data' => []]);
        }

        if ($request->method() === 'POST' && str_ends_with($path, '/properties')) {
            return Http::response(['data' => ['id' => 'channex-prop', 'attributes' => ['max_count_of_room_types' => 20, 'max_count_of_rate_plans' => 200]]]);
        }

        return $extra($request, $path);
    });
}

function structureResponse(Request $request, string $path): mixed
{
    if (str_ends_with($path, '/room_types')) {
        return Http::response(['data' => ['id' => 'channex-room']]);
    }

    if (str_ends_with($path, '/rate_plans')) {
        return Http::response(['data' => ['id' => 'channex-rate']]);
    }

    return Http::response(['data' => []]);
}

test('every channel route answers 404 until the property feature is turned on', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    $admin = channelAdmin();

    $this->actingAs($admin)
        ->get(route('admin.properties.channels.show', ['property' => $property->code]))
        ->assertNotFound();

    Feature::for($property)->activate(ChannelManager::class);

    $this->actingAs($admin)
        ->get(route('admin.properties.channels.show', ['property' => $property->code]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/properties/channels'));
});

test('a channel property of another property answers 404', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    [$other] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $otherChannel = ChannelTestHelper::synced($other);
    $otherOta = OtaChannel::factory()->create();
    $connection = ChannelConnection::factory()->create([
        'channel_property_id' => $otherChannel->id,
        'ota_channel_id' => $otherOta->id,
    ]);

    $this->actingAs(channelAdmin())
        ->get(route('admin.properties.channels.mapping', ['property' => $property->code, 'connection' => $connection->id]))
        ->assertNotFound();
});

test('the preview sends supported pairs and refuses day use, a per-bed plan on a room, and a dorm without beds', function () {
    [$property, $roomType, $perRoom] = ChannelTestHelper::sellableProperty();
    $dayUse = RatePlan::factory()->for($property)->dayUse()->create(['name' => 'Hourly']);
    $dayUse->roomTypes()->attach($roomType);
    $perBed = RatePlan::factory()->for($property)->perBed()->create(['name' => 'Bed plan']);
    $perBed->roomTypes()->attach($roomType);

    $dorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);
    $dormPlan = RatePlan::factory()->for($property)->perBed()->create(['name' => 'Dorm bed']);
    $dormPlan->roomTypes()->attach($dorm);

    $structure = app(ChannelStructurePreview::class)->forProperty($property);
    $rows = collect($structure->pairs)->keyBy(fn ($pair): string => $pair->ratePlan->name.'|'.$pair->roomType->name);

    expect($rows["{$perRoom->name}|{$roomType->name}"]->result->support)->toBe(ChannelSupport::Full)
        ->and($rows["{$dayUse->name}|{$roomType->name}"]->result->support)->toBe(ChannelSupport::Unsupported)
        ->and($rows["{$perBed->name}|{$roomType->name}"]->result->support)->toBe(ChannelSupport::Unsupported)
        ->and($rows["{$dormPlan->name}|{$dorm->name}"]->result->support)->toBe(ChannelSupport::Unsupported)
        ->and($rows["{$dormPlan->name}|{$dorm->name}"]->result->detail)->toBe('This dorm has no active beds.');

    $bedRoom = Room::factory()->for($property)->for($dorm)->create(['number' => 'D1']);
    Bed::factory()->for($bedRoom)->create(['label' => 'A']);

    expect(app(ChannelCapability::class)->forPair($dorm, $dormPlan)->support)->toBe(ChannelSupport::Full);
});

test('a sync saves the ids and sell modes, and running it again updates instead of duplicating', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    channexFake(structureResponse(...));

    $result = app(SyncChannelStructure::class)(null, $property);

    expect($result->ok)->toBeTrue();
    $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->firstOrFail();
    expect($channelProperty->status)->toBe(ChannelPropertyStatus::Synced)
        ->and($channelProperty->external_property_id)->toBe('channex-prop')
        ->and(ChannelRatePlanMapping::query()->where('channel_property_id', $channelProperty->id)->value('sell_mode'))->toBe(ChannelSellMode::PerRoom);

    app(SyncChannelStructure::class)(null, $property);

    expect(ChannelProperty::query()->where('property_id', $property->id)->count())->toBe(1)
        ->and(ChannelRatePlanMapping::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(1);
});

test('a sync that stops part-way keeps the ids it already saved and records the error', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    channexFake(function (Request $request, string $path): mixed {
        if (str_ends_with($path, '/rate_plans') && $request->method() === 'POST') {
            return Http::response(['errors' => ['title' => 'Invalid sell mode']], 422);
        }

        return structureResponse($request, $path);
    });

    $result = app(SyncChannelStructure::class)(null, $property);
    $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->firstOrFail();

    expect($result->ok)->toBeFalse()
        ->and($channelProperty->status)->toBe(ChannelPropertyStatus::Error)
        ->and($channelProperty->last_error)->toContain('422')
        ->and($channelProperty->roomTypeMappings()->count())->toBe(1)
        ->and($channelProperty->ratePlanMappings()->count())->toBe(0);
});

test('starting a sync queues it and reports progress, and refuses a second run while it is active', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    Queue::fake();
    $admin = channelAdmin();

    $this->actingAs($admin)
        ->post(route('admin.properties.channels.sync', ['property' => $property->code]))
        ->assertRedirect(route('admin.properties.channels.show', ['property' => $property->code]));

    Queue::assertPushed(SyncChannelStructureJob::class);

    $this->actingAs($admin)
        ->post(route('admin.properties.channels.sync', ['property' => $property->code]))
        ->assertRedirect();

    expect(app(ChannelSyncProgress::class)->isActive($property->id))->toBeTrue();
});

test('connecting a channel saves a draft, refuses a duplicate, and never stores a password', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    ChannelTestHelper::synced($property);
    $ota = OtaChannel::factory()->create(['channex_code' => 'Agoda', 'is_active' => true]);
    Http::fake([
        '*/channels/adapter*' => Http::response(['data' => ['params' => ['hotel_id' => ['type' => 'string', 'title' => 'Hotel ID', 'position' => 1], 'password' => ['type' => 'hidden']]]]),
        '*/channels/test_connection*' => Http::response(['data' => ['success' => true]]),
        '*/channels' => Http::response(['data' => ['id' => 'chan-1']]),
    ]);
    $admin = channelAdmin();
    $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->firstOrFail();

    $result = app(ConnectChannel::class)($admin, $channelProperty, $ota, ['hotel_id' => '12345', 'password' => 'secret']);

    expect($result->ok)->toBeTrue();
    $connection = ChannelConnection::query()->firstOrFail();
    expect($connection->status)->toBe(ChannelConnectionStatus::Draft)
        ->and($connection->settings)->toBe(['hotel_id' => '12345'])
        ->and(json_encode($connection->settings))->not->toContain('secret');

    $again = app(ConnectChannel::class)($admin, $channelProperty, $ota, ['hotel_id' => '12345']);

    expect($again->ok)->toBeFalse()->and(ChannelConnection::query()->count())->toBe(1);
});

test('a mapping line from another channel property is refused, and a valid line is saved after Channex accepts it', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    $ota = OtaChannel::factory()->create(['channex_code' => 'Agoda']);
    $connection = ChannelConnection::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $ota->id,
        'settings' => ['hotel_id' => '12345'],
    ]);
    $mapping = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    [$otherProperty, $otherRoomType, $otherPlan] = ChannelTestHelper::sellableProperty();
    $otherMapping = ChannelTestHelper::mapPair(ChannelTestHelper::synced($otherProperty), $otherRoomType, $otherPlan);
    Http::fake(['*' => Http::response(['data' => [
        'id' => 'chan-1',
        'rate_params' => ['primary_occ' => [], 'occupancy' => []],
        'pricing_type' => 'occupancy',
        'rooms' => [['id' => 'room', 'title' => 'Deluxe', 'rates' => [['id' => 'rate', 'title' => 'Basic', 'occupancies' => [2]]]]],
    ]])]);

    $foreign = app(SaveChannelMapping::class)(channelAdmin(), $connection, [[
        'rate_plan_mapping_id' => $otherMapping->id,
        'occupancy' => 2,
        'ota' => 'room|rate',
    ]]);

    expect($foreign->ok)->toBeFalse();

    $saved = app(SaveChannelMapping::class)(channelAdmin(), $connection, [[
        'rate_plan_mapping_id' => $mapping->id,
        'occupancy' => 2,
        'ota' => 'room|rate',
    ]]);

    expect($saved->ok)->toBeTrue($saved->message)
        ->and($connection->refresh()->status)->toBe(ChannelConnectionStatus::Mapped)
        ->and($connection->otaMappings()->count())->toBe(1);

    $rows = app(ChannelMappingRows::class)->forConnection($connection, [
        ['id' => 'room', 'rates' => [['id' => 'rate', 'occupancies' => [2]]]],
    ]);
    expect($rows[0]->toArray())->toHaveKey('ratePlanMappingId', (string) $mapping->id);
});

test('channel child fees preserve the exact per-room decimal amount', function (): void {
    [, , $plan] = ChannelTestHelper::sellableProperty();
    $plan->update(['extra_child_amount' => '15.09']);

    expect(app(ChannelCapability::class)->childFee($plan->refresh()))->toBe('15.09');
});

test('the plan for unmapped OTA rates must be a plan of this property that is on the channel manager', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    [$other, $otherRoom, $otherPlan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $connection = ChannelConnection::factory()->create(['channel_property_id' => $channelProperty->id]);
    $admin = channelAdmin();

    expect(app(SetChannelUnmappedRatePlan::class)($admin, $connection, $otherPlan->id)->ok)->toBeFalse();
    expect(app(SetChannelUnmappedRatePlan::class)($admin, $connection, $plan->id)->ok)->toBeTrue()
        ->and($connection->refresh()->unmapped_rate_plan_id)->toBe($plan->id);
});

test('a staff member without the admin gate cannot open the channel tab', function () {
    [$property] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);

    $this->actingAs(channelStaff($property))
        ->get(route('admin.properties.channels.show', ['property' => $property->code]))
        ->assertNotFound();
});
