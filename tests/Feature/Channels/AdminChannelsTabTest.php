<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelAlertEvent;
use App\Features\ChannelManager;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\OtaChannel;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Channels\ChannelOverview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'super-secret-channex-api-key',
        'services.channex.group_id' => 'grp-1',
        'services.channex.webhook_secret' => 'super-secret-channex-webhook',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

function secAdmin(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

test('admin tab enforces feature flag, admin gate, 2fa, and property boundaries', function () {
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    [$otherProperty] = ChannelTestHelper::sellableProperty();

    $admin = secAdmin();
    $adminNo2fa = User::factory()->admin()->create();
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    // Feature off -> 404 even for admin.
    $this->actingAs($admin)->get(route('admin.properties.channels.show', $property->code))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.properties.channels.certification', $property->code))->assertNotFound();

    Feature::for($property)->activate(ChannelManager::class);
    Feature::for($otherProperty)->activate(ChannelManager::class);
    $otherChannelProp = ChannelTestHelper::synced($otherProperty);

    $alert = ChannelAlert::factory()->for($channelProperty)->create(['event' => ChannelAlertEvent::SyncError, 'payload' => ['message' => 'Timeout']]);
    $foreignAlert = ChannelAlert::factory()->for($otherChannelProp)->create();
    $foreignRevision = ChannelBookingRevision::factory()->for($otherChannelProp)->create();
    $foreignConnection = ChannelConnection::factory()->active()->create(['channel_property_id' => $otherChannelProp->id]);

    // Missing 2FA -> redirect on mutations.
    $this->actingAs($adminNo2fa)
        ->post(route('admin.properties.channels.alerts.resolve', [$property->code, $alert]))
        ->assertRedirect();
    expect($alert->refresh()->resolved_at)->toBeNull();

    // Cross-property targets -> 404.
    $this->actingAs($admin)->post(route('admin.properties.channels.alerts.resolve', [$property->code, $foreignAlert]))->assertNotFound();
    $this->actingAs($admin)->post(route('admin.properties.channels.revisions.retry', [$property->code, $foreignRevision]))->assertNotFound();
    $this->actingAs($admin)->post(route('admin.properties.channels.import-bookings', [$property->code, $foreignConnection]))->assertNotFound();
});

test('admin tab renders synced items, open alerts, failed and recent bookings, recovery, full refresh, test connection, and certification checklist without leaking secrets', function () {
    $bookingCom = OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom', 'sort_order' => 1]);
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'sort_order' => 2, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    PropertyTestHelper::addStaff($property);
    Feature::for($property)->activate(ChannelManager::class);

    $channelProperty = ChannelTestHelper::synced($property);
    $pair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);
    $connection = ChannelConnection::factory()->active()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $bookingCom->id,
        'external_channel_id' => 'ext-bdc-1',
        'settings' => ['hotel_id' => '554433'],
    ]);

    ChannelAriChange::factory()->for($channelProperty)->create([
        'sent_at' => now(),
        'task_id' => 'task-cert-123',
    ]);
    $alert = ChannelAlert::factory()->for($channelProperty)->create([
        'event' => ChannelAlertEvent::BookingNotSaved,
        'external_booking_id' => 'bk-retry',
        'revision_id' => 'rev-retry',
        'payload' => ['booking_id' => 'bk-retry', 'message' => 'Unmapped rate'],
    ]);
    $failedRevision = ChannelBookingRevision::factory()->for($channelProperty)->create([
        'channel_connection_id' => $connection->id,
        'external_booking_id' => 'bk-retry',
        'revision_id' => 'rev-retry',
        'payload' => [
            'id' => 'rev-retry',
            'booking_id' => 'bk-retry',
            'status' => 'new',
            'ota_name' => 'Booking.com',
            'unique_id' => 'BDC-RETRY',
            'currency' => 'MYR',
            'amount' => '200.00',
            'payment_collect' => 'property',
            'customer' => ['name' => 'Maya', 'surname' => 'Lin'],
            'rooms' => [[
                'room_type_id' => 'rt-'.$roomType->id,
                'rate_plan_id' => $pair->external_rate_plan_id,
                'checkin_date' => now()->addDays(2)->toDateString(),
                'checkout_date' => now()->addDays(3)->toDateString(),
                'occupancy' => ['adults' => 2],
                'amount' => '200.00',
            ]],
        ],
        'error' => 'Temporary mapping gap',
    ]);

    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => now()->addDays(2)->toDateString(), 'amount' => '200.00']);

    $admin = secAdmin();

    $response = $this->actingAs($admin)
        ->get(route('admin.properties.channels.show', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/properties/channels')
            ->has('synced', 1)
            ->where('synced.0.name', $roomType->name)
            ->has('failedBookings', 1)
            ->has('alerts', 1)
            ->has('recentBookings', 1)
            ->where('otas.0.canImport', true)
            ->where('certification.readyForStagingTest', true)
            ->where('certification.stagingVerified', false)
            ->where('certification.lastAriTaskId', 'task-cert-123'));

    // Ensure Channex API key & webhook secret never appear in admin props.
    expect($response->getContent())
        ->not->toContain('super-secret-channex-api-key')
        ->not->toContain('super-secret-channex-webhook');

    // Retry failed revision -> saves, acks, resolves alert.
    Http::fake([
        'https://channex.test/api/v1/booking_revisions/rev-retry/ack' => Http::response(['meta' => ['message' => 'ok']]),
        'https://channex.test/api/v1/channels/ext-bdc-1/action/load_future_reservations' => Http::response(['meta' => ['message' => 'queued']]),
        'https://channex.test/api/v1/channels/adapter*' => Http::response(['data' => ['params' => ['hotel_id' => ['type' => 'string', 'title' => 'Hotel ID', 'position' => 1], 'password' => ['type' => 'password', 'title' => 'Password', 'position' => 2]]]]),
        'https://channex.test/api/v1/channels/test_connection*' => Http::response(['data' => ['success' => true]]),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.properties.channels.revisions.retry', [$property->code, $failedRevision]))
        ->assertRedirect(route('admin.properties.channels.show', $property->code));

    expect($failedRevision->refresh()->acknowledged_at)->not->toBeNull()
        ->and($alert->refresh()->resolved_at)->not->toBeNull();

    // Certification endpoint now observes both sent ARI task and acked booking.
    $this->actingAs($admin)
        ->getJson(route('admin.properties.channels.certification', $property->code))
        ->assertOk()
        ->assertJsonPath('stagingVerified', true)
        ->assertJsonPath('lastAriTaskId', 'task-cert-123');

    // Full refresh queues ARI flush.
    Queue::fake();
    $this->actingAs($admin)
        ->post(route('admin.properties.channels.full-refresh', $property->code))
        ->assertRedirect(route('admin.properties.channels.show', $property->code));
    Queue::assertPushed(FlushChannelAriJob::class);

    // Import future bookings calls Channex cleanly.
    $this->actingAs($admin)
        ->post(route('admin.properties.channels.import-bookings', [$property->code, $connection]))
        ->assertRedirect(route('admin.properties.channels.show', $property->code));

    // Malformed nested setting -> 422 validation error, never 500.
    $this->actingAs($admin)
        ->postJson(route('admin.properties.channels.connect.test', [$property->code, $bookingCom]), [
            'input' => ['hotel_id' => ['nested' => 'array']],
        ])
        ->assertUnprocessable();

    // Connection test endpoint returns JSON without saving connection or accepting password params.
    $this->actingAs($admin)
        ->postJson(route('admin.properties.channels.connect.test', [$property->code, $bookingCom]), [
            'input' => ['hotel_id' => '998877', 'password' => 'never-keep-this'],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(ChannelConnection::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(1);

    // SEC-02 invariant check: no PropertyOtaCredential table or password columns exist.
    expect(Schema::hasTable('property_ota_credentials'))->toBeFalse();
});

test('admin overview runs in a fixed query count regardless of mapped room types and revisions', function () {
    $countQueries = function (int $items): int {
        [$property, $baseType, $basePlan] = ChannelTestHelper::sellableProperty();
        $channelProperty = ChannelTestHelper::synced($property);
        ChannelTestHelper::mapPair($channelProperty, $baseType, $basePlan);

        for ($i = 0; $i < $items; $i++) {
            $rt = RoomType::factory()->for($property)->create();
            Room::factory()->for($property)->for($rt)->create();
            $rp = RatePlan::factory()->for($property)->create();
            $rp->roomTypes()->attach($rt);
            ChannelTestHelper::mapPair($channelProperty, $rt, $rp);
            ChannelBookingRevision::factory()->for($channelProperty)->create();
            ChannelAlert::factory()->for($channelProperty)->create();
        }

        $overview = app(ChannelOverview::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $overview->status($property);
        $overview->otaRows($property);
        $overview->synced($property);
        $overview->failedBookings($property);
        $overview->alerts($property);
        $overview->recentBookings($property);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($countQueries(5))->toBe($countQueries(1));
});
