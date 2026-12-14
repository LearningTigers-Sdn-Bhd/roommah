<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelConnectionStatus;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\ChannelManager;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\OtaChannel;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Channels\ChannelOwnerOverview;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

test('owner channels page enforces permissions, live state, feature gate, and hides Channex internals and unsaved bookings', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $otherProperty = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);
    $otherOwner = PropertyTestHelper::addStaff($otherProperty, DefaultRoleEnum::Owner);

    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);
    Room::factory()->for($property)->for($roomType)->create(['number' => '101']);
    $plan = RatePlan::factory()->for($property)->create(['name' => 'Standard']);
    $plan->roomTypes()->attach($roomType);
    $dayUse = RatePlan::factory()->for($property)->dayUse()->create(['name' => 'Day Use']);
    $dayUse->roomTypes()->attach($roomType);

    // Feature off -> 404.
    $this->actingAs($owner)->get(route('channels.index', $property->code))->assertNotFound();

    Feature::for($property)->activate(ChannelManager::class);
    Feature::for($otherProperty)->activate(ChannelManager::class);

    // Unauthorized staff -> 403; another property -> 404.
    $this->actingAs($frontDesk)->get(route('channels.index', $property->code))->assertForbidden();
    $this->actingAs($otherOwner)->get(route('channels.index', $property->code))->assertNotFound();

    $channelProperty = ChannelTestHelper::synced($property);
    $channelProperty->update([
        'external_property_id' => 'chx-secret-prop-uuid',
        'last_error' => 'Channex upstream 429 error',
    ]);

    $agoda = OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda', 'channex_code' => 'Agoda']);
    $bookingCom = OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom']);

    $agodaConn = ChannelConnection::factory()->active()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $agoda->id,
        'external_channel_id' => 'chx-secret-channel-uuid',
        'settings' => ['hotel_id' => '999888777'],
        'last_error' => 'Secret admin error',
    ]);
    ChannelConnection::factory()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $bookingCom->id,
        'status' => ChannelConnectionStatus::Paused,
    ]);

    $reservation = Reservation::factory()->for($property)->create(['reference' => 'R-1042']);
    ChannelBookingRevision::factory()->for($channelProperty)->create([
        'channel_connection_id' => $agodaConn->id,
        'reservation_id' => $reservation->id,
        'processed_at' => now(),
        'acknowledged_at' => now(),
        'payload' => [
            'ota_name' => 'Agoda',
            'unique_id' => 'AG-SAVED-1',
            'customer' => ['name' => 'Tan', 'surname' => 'Wei'],
            'rooms' => [['checkin_date' => '2026-12-20', 'checkout_date' => '2026-12-22']],
        ],
    ]);
    // Unsaved error revision must NEVER appear on owner page.
    ChannelBookingRevision::factory()->for($channelProperty)->create([
        'channel_connection_id' => $agodaConn->id,
        'reservation_id' => null,
        'processed_at' => null,
        'error' => 'Internal Channex unmapped error',
        'payload' => [
            'ota_name' => 'Agoda',
            'unique_id' => 'AG-UNSAVED-ERR',
            'customer' => ['name' => 'Hidden', 'surname' => 'Row'],
            'rooms' => [[]],
        ],
    ]);

    $response = $this->actingAs($owner)
        ->get(route('channels.index', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('property/channels/index')
            ->has('channels', 2)
            ->where('channels.0.name', 'Agoda')
            ->where('channels.0.status', 'live')
            ->where('channels.0.bookings30d', 1)
            ->where('channels.1.name', 'Booking.com')
            ->where('channels.1.status', 'paused')
            ->has('capabilities', 2)
            ->has('recentBookings', 1)
            ->where('recentBookings.0.bookingCode', 'AG-SAVED-1')
            ->where('recentBookings.0.reservationReference', 'R-1042'));

    expect($response->getContent())
        ->not->toContain('chx-secret-prop-uuid')
        ->not->toContain('chx-secret-channel-uuid')
        ->not->toContain('999888777')
        ->not->toContain('Secret admin error')
        ->not->toContain('Channex')
        ->not->toContain('AG-UNSAVED-ERR');

    // Property paused state surfaces all owner channels as paused.
    $channelProperty->update(['status' => ChannelPropertyStatus::Paused]);
    $this->actingAs($owner)
        ->get(route('channels.index', $property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('channels.0.status', 'paused'));
});

test('owner channel overview runs in a fixed number of queries', function () {
    $countQueries = function (int $items): int {
        $property = PropertyTestHelper::createProperty(live: true);
        $channelProperty = ChannelTestHelper::synced($property);

        for ($i = 0; $i < $items; $i++) {
            $ota = OtaChannel::factory()->create();
            $conn = ChannelConnection::factory()->active()->create([
                'channel_property_id' => $channelProperty->id,
                'ota_channel_id' => $ota->id,
            ]);
            $rt = RoomType::factory()->for($property)->create();
            Room::factory()->for($property)->for($rt)->create();
            $rp = RatePlan::factory()->for($property)->create();
            $rp->roomTypes()->attach($rt);
            $res = Reservation::factory()->for($property)->create();
            ChannelBookingRevision::factory()->for($channelProperty)->create([
                'channel_connection_id' => $conn->id,
                'reservation_id' => $res->id,
                'processed_at' => now(),
                'acknowledged_at' => now(),
            ]);
        }

        $overview = app(ChannelOwnerOverview::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $overview->forProperty($property);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    expect($countQueries(5))->toBe($countQueries(1));
});
