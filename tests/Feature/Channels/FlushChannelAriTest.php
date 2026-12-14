<?php

declare(strict_types=1);

use App\Actions\Channels\FlushChannelAri;
use App\Actions\Channels\QueueChannelFullSync;
use App\Actions\Channels\RecordChannelAriChange;
use App\Enums\Channels\AriChangeKind;
use App\Enums\Channels\ChannelSellMode;
use App\Events\Rates\RatesChanged;
use App\Features\ChannelManager;
use App\Integrations\Channex\ChannexClient;
use App\Integrations\Channex\ChannexRetryLater;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\Channels\ChannelAriChange;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

test('flushing sends compressed rates, restrictions, mapped sell modes, and availability in one call each', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $roomType->update(['max_adults' => 3, 'base_occupancy' => 2]);
    Room::factory()->for($property)->for($roomType)->create(['number' => '102']);
    $plan->update(['extra_adult_amount' => '40.00']);

    $dorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);
    $dormRoom = Room::factory()->for($property)->for($dorm)->create(['number' => 'D1']);
    Bed::factory()->for($dormRoom)->count(3)->create();
    $dormPlan = RatePlan::factory()->for($property)->perBed()->create(['name' => 'Dorm Bed']);
    $dormPlan->roomTypes()->attach($dorm);

    $channelProperty = ChannelTestHelper::synced($property);
    $roomPair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $roomPair->update(['sell_mode' => ChannelSellMode::PerPerson]);
    ChannelTestHelper::mapPair($channelProperty, $dorm, $dormPlan);

    $d1 = now()->addDay()->toDateString();
    $d2 = now()->addDays(2)->toDateString();
    $d3 = now()->addDays(3)->toDateString();

    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d1, 'amount' => '100.00', 'min_stay' => 2]);
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d2, 'amount' => '100.00', 'min_stay' => 2]);
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d3, 'amount' => '0.00']);
    Rate::factory()->forPlanAndRoom($dormPlan, $dorm)->create(['date' => $d1, 'amount' => '35.00']);

    RoomBlock::factory()->for($property)->for($dormRoom)->create(['starts_on' => $d1, 'ends_on' => $d1]);

    ChannelAriChange::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'kind' => AriChangeKind::Rates,
        'date_from' => $d1,
        'date_to' => $d3,
    ]);
    ChannelAriChange::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'room_type_id' => $dorm->id,
        'rate_plan_id' => null,
        'kind' => AriChangeKind::Availability,
        'date_from' => $d1,
        'date_to' => $d2,
    ]);

    $sent = [];
    Http::fake(function (Request $request) use (&$sent) {
        $sent[parse_url($request->url(), PHP_URL_PATH) ?? ''][] = $request->data();

        return Http::response(['data' => [['id' => 'task-123']]]);
    });

    $retryAfter = app(FlushChannelAri::class)($channelProperty);

    expect($retryAfter)->toBeNull()
        ->and($sent)->toHaveKeys(['/api/v1/restrictions', '/api/v1/availability'])
        ->and($sent['/api/v1/restrictions'])->toHaveCount(1)
        ->and($sent['/api/v1/availability'])->toHaveCount(1);

    $restrictionValues = $sent['/api/v1/restrictions'][0]['values'];
    expect($restrictionValues)->toHaveCount(2)
        ->and($restrictionValues[0]['date_from'])->toBe($d1)
        ->and($restrictionValues[0]['date_to'])->toBe($d2)
        ->and($restrictionValues[0]['stop_sell'])->toBeFalse()
        ->and($restrictionValues[0]['min_stay_arrival'])->toBe(2)
        ->and($restrictionValues[0]['rates'])->toBe([
            ['occupancy' => 1, 'rate' => '100.00'],
            ['occupancy' => 2, 'rate' => '100.00'],
            ['occupancy' => 3, 'rate' => '140.00'],
        ])
        ->and($restrictionValues[1]['date_from'])->toBe($d3)
        ->and($restrictionValues[1]['stop_sell'])->toBeTrue()
        ->and($restrictionValues[1])->not->toHaveKey('rate')
        ->and($restrictionValues[1])->not->toHaveKey('rates');

    $availabilityValues = $sent['/api/v1/availability'][0]['values'];
    expect($availabilityValues[0]['availability'])->toBe(0)
        ->and($availabilityValues[1]['availability'])->toBe(3);

    expect(ChannelAriChange::query()->waiting()->count())->toBe(0)
        ->and(ChannelAriChange::query()->first()->task_id)->toBe('task-123')
        ->and($channelProperty->refresh()->changes_sent_at)->not->toBeNull();
});

test('new changes arriving during HTTP delivery are never marked sent by the in-flight batch', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    $d1 = now()->addDay()->toDateString();
    $d2 = now()->addDays(2)->toDateString();
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d1, 'amount' => '120.00']);

    $firstOutbox = ChannelAriChange::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'kind' => AriChangeKind::Rates,
        'date_from' => $d1,
        'date_to' => $d1,
    ]);

    Http::fake(function () use ($property, $roomType, $plan, $d1, $d2) {
        // Simulate a staff edit arriving for the same date AND next date while the HTTP call is in flight.
        app(RecordChannelAriChange::class)(new RatesChanged($property->id, $d1, $d2, $roomType->id, $plan->id));

        return Http::response(['data' => [['id' => 'task-batch-1']]]);
    });

    (new FlushChannelAriJob($channelProperty->id))->handle(app(FlushChannelAri::class));

    expect($firstOutbox->refresh()->sent_at)->not->toBeNull()
        ->and($firstOutbox->task_id)->toBe('task-batch-1');

    $pending = ChannelAriChange::query()->where('channel_property_id', $channelProperty->id)->waiting()->sole();
    expect($pending->id)->not->toBe($firstOutbox->id)
        ->and($pending->date_from->toDateString())->toBe($d1)
        ->and($pending->date_to->toDateString())->toBe($d2);

    Queue::assertPushed(FlushChannelAriJob::class);
});

test('an older batch whose claim was superseded cannot mark newer rows as sent', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    $d1 = now()->addDay()->toDateString();
    $row = ChannelAriChange::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'kind' => AriChangeKind::Rates,
        'date_from' => $d1,
        'date_to' => $d1,
    ]);

    Http::fake(function () use ($row) {
        // Simulate a newer worker stealing an expired claim mid-flight.
        $row->update(['batch_token' => 'newer-worker-token', 'claimed_at' => now()]);

        return Http::response(['data' => [['id' => 'task-old']]]);
    });

    app(FlushChannelAri::class)($channelProperty);

    expect($row->refresh()->sent_at)->toBeNull()
        ->and($row->batch_token)->toBe('newer-worker-token');
});

test('429 Retry-After, 5xx, timeouts, and 422 warnings keep waiting changes and recover on retry or full sync', function () {
    Queue::fake();
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    $d1 = now()->addDay()->toDateString();
    $change = ChannelAriChange::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'room_type_id' => $roomType->id,
        'rate_plan_id' => $plan->id,
        'kind' => AriChangeKind::Rates,
        'date_from' => $d1,
        'date_to' => $d1,
    ]);

    Http::fakeSequence()
        ->push(['errors' => 'rate limited'], 429, ['Retry-After' => '95'])
        ->push(['errors' => 'upstream'], 503)
        ->pushFailedConnection()
        ->push(['meta' => ['warnings' => ['rate too low']]], 200)
        ->push(['data' => [['id' => 'task-recovered']]], 200)
        ->push(['data' => [['id' => 'task-avail']]], 200);

    // 1. 429 honours Retry-After
    $wait = app(FlushChannelAri::class)($channelProperty->refresh());
    expect($wait)->toBe(95)
        ->and($change->refresh()->sent_at)->toBeNull()
        ->and($change->attempts)->toBe(1)
        ->and($channelProperty->refresh()->paused_until)->not->toBeNull();

    // 2. 503 uses exponential backoff (attempts=2 -> 120s)
    $channelProperty->update(['paused_until' => null]);
    $wait2 = app(FlushChannelAri::class)($channelProperty->refresh());
    expect($wait2)->toBe(120)
        ->and($change->refresh()->attempts)->toBe(2)
        ->and($change->sent_at)->toBeNull();

    // 3. Timeout (ConnectionException) defers without dropping
    $channelProperty->update(['paused_until' => null]);
    $wait3 = app(FlushChannelAri::class)($channelProperty->refresh());
    expect($wait3)->toBe(240)
        ->and($change->refresh()->attempts)->toBe(3)
        ->and($change->sent_at)->toBeNull();

    // 4. 200 with meta.warnings refuses and skips on incremental flush
    $channelProperty->update(['paused_until' => null]);
    $wait4 = app(FlushChannelAri::class)($channelProperty->refresh());
    expect($wait4)->toBeNull()
        ->and($change->refresh()->sent_at)->toBeNull()
        ->and($change->last_error)->toContain('rate too low');

    expect(app(FlushChannelAri::class)($channelProperty->refresh()))->toBeNull();
    expect($change->refresh()->last_error)->toContain('rate too low');

    // 5. Full sync retries errored rows and marks full_synced_at
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d1, 'amount' => '150.00']);
    expect(app(FlushChannelAri::class)($channelProperty->refresh(), full: true))->toBeNull()
        ->and($change->refresh()->sent_at)->not->toBeNull()
        ->and($change->last_error)->toBeNull()
        ->and($channelProperty->refresh()->full_synced_at)->not->toBeNull();
});

test('ChannexClient enforces the per-property per-endpoint ARI rate budget', function () {
    Http::fake(['*' => Http::response(['data' => []])]);
    $client = app(ChannexClient::class);
    $body = ['values' => [['property_id' => 'prop-budget-test']]];

    for ($i = 0; $i < ChannexClient::CALLS_PER_MINUTE; $i++) {
        $client->post('/restrictions', $body);
    }

    expect(fn () => $client->post('/restrictions', $body))->toThrow(ChannexRetryLater::class);

    // Availability has its own independent budget
    $client->post('/availability', $body);
});

test('full sync enforces 24-hour admin and 12-hour nightly limits and nightly command staggers synced properties', function () {
    Queue::fake();
    [$p1, $r1, $plan1] = ChannelTestHelper::sellableProperty();
    Feature::for($p1)->activate(ChannelManager::class);
    $cp1 = ChannelTestHelper::synced($p1);
    ChannelTestHelper::mapPair($cp1, $r1, $plan1);

    [$p2, $r2, $plan2] = ChannelTestHelper::sellableProperty();
    Feature::for($p2)->activate(ChannelManager::class);
    $cp2 = ChannelTestHelper::synced($p2);
    ChannelTestHelper::mapPair($cp2, $r2, $plan2);
    $cp2->update(['full_synced_at' => now()->subHours(13)]);

    [$p3] = ChannelTestHelper::sellableProperty();
    Feature::for($p3)->activate(ChannelManager::class);
    $cp3 = ChannelTestHelper::synced($p3);
    $cp3->update(['full_synced_at' => now()->subHours(2)]);

    $admin = User::factory()->admin()->withTwoFactor()->create();
    expect(app(QueueChannelFullSync::class)($cp2, $admin)->ok)->toBeFalse()
        ->and(app(QueueChannelFullSync::class)($cp1, $admin)->ok)->toBeTrue();

    $this->artisan('channels:full-sync')->assertSuccessful();

    Queue::assertPushed(FlushChannelAriJob::class, fn (FlushChannelAriJob $job): bool => $job->channelPropertyId === $cp2->id && $job->full);
    Queue::assertNotPushed(FlushChannelAriJob::class, fn (FlushChannelAriJob $job): bool => $job->channelPropertyId === $cp3->id);
});
