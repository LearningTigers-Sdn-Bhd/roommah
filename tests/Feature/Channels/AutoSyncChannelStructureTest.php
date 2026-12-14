<?php

declare(strict_types=1);

use App\Actions\Channels\RecordChannelSyncProgress;
use App\Actions\Channels\ScheduleChannelStructureSync;
use App\Actions\Channels\SyncChannelStructure;
use App\Actions\Rates\CreateRatePlan;
use App\Actions\Rates\SyncRatePlanRoomTypes;
use App\Actions\Rates\UpdateRatePlan;
use App\Actions\Rooms\CreateRoomType;
use App\Actions\Rooms\UpdateRoomType;
use App\Enums\Channels\AriChangeKind;
use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Channels\ChannelSellMode;
use App\Enums\Channels\ChannelSyncState;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\ChannelManager;
use App\Jobs\Channels\AutoSyncChannelStructureJob;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\User;
use App\Services\Channels\ChannelSyncProgress;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

test('a structure change schedules a debounced sync and replaces the cache token on repeated edits', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    app(ScheduleChannelStructureSync::class)($property->id);
    $first = Cache::get(ScheduleChannelStructureSync::key($property->id));
    app(ScheduleChannelStructureSync::class)($property->id);
    $second = Cache::get(ScheduleChannelStructureSync::key($property->id));

    expect($second)->not->toBe($first)
        ->and(app(ChannelSyncProgress::class)->isWaiting($property->id))->toBeTrue();

    Queue::assertPushed(AutoSyncChannelStructureJob::class, 2);
    Queue::assertPushed(
        AutoSyncChannelStructureJob::class,
        fn (AutoSyncChannelStructureJob $job): bool => $job->token === $second && $job->delay !== null,
    );
});

test('only the job with the latest token syncs and logs no admin causer', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $roomType->update(['name' => 'Deluxe King Plus']);

    Http::fake([
        '*/rate_plans?*' => Http::response(['data' => []]),
        '*/properties/*' => Http::response(['data' => ['id' => $channelProperty->external_property_id, 'attributes' => ['max_count_of_room_types' => 20, 'max_count_of_rate_plans' => 200]]]),
        '*/room_types/*' => Http::response(['data' => ['id' => 'rt-'.$roomType->id]]),
        '*/rate_plans' => Http::response(['data' => ['id' => 'rp-new']]),
    ]);

    Cache::put(ScheduleChannelStructureSync::key($property->id), 'latest', now()->addMinutes(30));

    AutoSyncChannelStructureJob::dispatchSync($property->id, 'older');
    Http::assertNothingSent();

    AutoSyncChannelStructureJob::dispatchSync($property->id, 'latest');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && str_contains($request->url(), '/room_types/')
        && ($request->data()['room_type']['title'] ?? null) === 'Deluxe King Plus');

    expect(Cache::has(ScheduleChannelStructureSync::key($property->id)))->toBeFalse()
        ->and(app(ChannelSyncProgress::class)->forProperty($property->id)['state'])->toBe(ChannelSyncState::Done)
        ->and(Activity::query()->where('event', 'channel.structure_synced')->sole()->causer_id)->toBeNull();
});

test('unsynced properties or properties with the channel manager off do not schedule auto sync', function () {
    Queue::fake();
    [$unsynced] = ChannelTestHelper::sellableProperty();
    Feature::for($unsynced)->activate(ChannelManager::class);

    [$off, $offRoom, $offPlan] = ChannelTestHelper::sellableProperty();
    $offChannel = ChannelTestHelper::synced($off);
    ChannelTestHelper::mapPair($offChannel, $offRoom, $offPlan);

    app(ScheduleChannelStructureSync::class)($unsynced->id);
    app(ScheduleChannelStructureSync::class)($off->id);

    Queue::assertNothingPushed();
});

test('an active sync makes the automatic sync wait and a failure records an alert', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    Http::fake(['*' => Http::response(['errors' => ['title' => ['taken']]], 422)]);
    Cache::put(ScheduleChannelStructureSync::key($property->id), 'token', now()->addMinutes(30));
    app(RecordChannelSyncProgress::class)($property->id, ChannelSyncState::Running, 1, 5);

    AutoSyncChannelStructureJob::dispatchSync($property->id, 'token');
    Http::assertNothingSent();
    expect(Cache::get(ScheduleChannelStructureSync::key($property->id)))->toBe('token');

    app(RecordChannelSyncProgress::class)($property->id, ChannelSyncState::Done);
    AutoSyncChannelStructureJob::dispatchSync($property->id, 'token');

    $alert = ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->sole();
    expect($alert->event)->toBe(ChannelAlertEvent::StructureSyncFailed)
        ->and($alert->payload['message'])->toContain('422')
        ->and(app(ChannelSyncProgress::class)->forProperty($property->id)['state'])->toBe(ChannelSyncState::Failed);
});

test('staff edits to room types, rate plans and links schedule a sync while plain description edits do not', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);

    $pushed = static fn (): int => Queue::pushed(AutoSyncChannelStructureJob::class)->count();
    $before = $pushed();

    app(UpdateRatePlan::class)($owner, $plan, ['name' => 'Standard Rate']);
    expect($pushed() - $before)->toBe(1);

    app(UpdateRatePlan::class)($owner, $plan->refresh(), ['description' => 'Plain description only']);
    expect($pushed() - $before)->toBe(1);

    $suite = app(CreateRoomType::class)($property, $owner, ['name' => 'Suite', 'max_adults' => 4, 'max_children' => 2, 'base_occupancy' => 2, 'sell_unit' => 'room']);
    expect($pushed() - $before)->toBe(2);

    app(UpdateRoomType::class)($owner, $roomType->refresh(), ['max_adults' => 4]);
    expect($pushed() - $before)->toBe(3);

    $otherPlan = app(CreateRatePlan::class)($property, $owner, ['name' => 'Weekend', 'pricing_basis' => 'per_room'], [$roomType->id]);
    expect($pushed() - $before)->toBe(4);

    app(SyncRatePlanRoomTypes::class)($owner, $otherPlan, [$roomType->id, $suite->id]);
    expect($pushed() - $before)->toBe(5);
});

test('re-syncing a plan whose sell mode changed replaces it at Channex and queues a 500-day pair refresh', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $roomType->update(['max_adults' => 4, 'base_occupancy' => 2]);
    $channelProperty = ChannelTestHelper::synced($property);
    $mapping = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $plan->update(['extra_adult_amount' => '25.00']);

    Http::fake([
        '*/properties/*' => Http::response(['data' => ['id' => $channelProperty->external_property_id, 'attributes' => ['max_count_of_room_types' => 20, 'max_count_of_rate_plans' => 200]]]),
        '*/rate_plans?*' => Http::response(['data' => [[
            'id' => $mapping->external_rate_plan_id,
            'attributes' => ['title' => "{$plan->name} · {$roomType->name}", 'sell_mode' => 'per_room'],
        ]]]),
        '*/channels*' => Http::response(['data' => []]),
        '*/rate_plans/*' => Http::response([], 200),
        '*/room_types/*' => Http::response(['data' => ['id' => 'rt-'.$roomType->id]]),
        '*/rate_plans' => Http::response(['data' => ['id' => 'rp-replaced']]),
    ]);

    $result = app(SyncChannelStructure::class)(null, $property);

    expect($result->ok)->toBeTrue()
        ->and(ChannelRatePlanMapping::query()->whereKey($mapping->id)->value('sell_mode'))->toBe(ChannelSellMode::PerPerson)
        ->and(ChannelRatePlanMapping::query()->whereKey($mapping->id)->value('external_rate_plan_id'))->toBe('rp-replaced');

    $queued = ChannelAriChange::query()
        ->where('channel_property_id', $channelProperty->id)
        ->where('room_type_id', $roomType->id)
        ->where('rate_plan_id', $plan->id)
        ->where('kind', AriChangeKind::Rates)
        ->sole();

    expect($queued->sent_at)->toBeNull()
        ->and((int) $queued->date_from->diffInDays($queued->date_to))->toBe(499);
});

test('the admin channels tab exposes syncWaiting while an automatic sync is debounced', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    Feature::for($property)->activate(ChannelManager::class);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    app(ScheduleChannelStructureSync::class)($property->id);
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->get(route('admin.properties.channels.show', ['property' => $property->code]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('status.syncWaiting', true)->where('status.syncState', 'idle'));
});
