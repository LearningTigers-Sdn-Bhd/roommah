<?php

declare(strict_types=1);

use App\Actions\Channels\IngestChannelBooking;
use App\Actions\Channels\StoreChannelRevision;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\OtaChannel;
use App\Models\Guests\Guest;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Notifications\Channels\ChannelBookingCancelled;
use App\Notifications\Channels\ChannelBookingReceived;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    config([
        'services.channex.api_key' => 'test-key',
        'services.channex.group_id' => 'test-group',
        'services.channex.base_url' => 'https://channex.test/api/v1',
    ]);
});

function sampleChannexRevision(string $revisionId, string $bookingId, string $status, string $externalRoomTypeId, ?string $externalRatePlanId, array $overrides = []): array
{
    return array_replace_recursive([
        'id' => $revisionId,
        'booking_id' => $bookingId,
        'status' => $status,
        'inserted_at' => '2026-12-14T10:00:00Z',
        'ota_name' => 'Booking.com',
        'channel_id' => 'ch-1',
        'unique_id' => "BDC-{$bookingId}",
        'currency' => 'MYR',
        'amount' => '300.00',
        'payment_collect' => 'property',
        'notes' => 'Late check-in requested',
        'customer' => [
            'name' => 'Alice',
            'surname' => 'Tan',
            'mail' => 'alice@example.com',
            'phone' => '+60123334444',
            'country' => 'MY',
        ],
        'rooms' => [[
            'room_type_id' => $externalRoomTypeId,
            'rate_plan_id' => $externalRatePlanId,
            'checkin_date' => now()->addDays(2)->toDateString(),
            'checkout_date' => now()->addDays(4)->toDateString(),
            'occupancy' => ['adults' => 2, 'children' => 1, 'infants' => 0, 'ages' => [7]],
            'amount' => '300.00',
        ]],
    ], $overrides);
}

test('new booking ingests cleanly, overrides restrictions, flags over-capacity, strips OTA support contact, and notifies staff', function () {
    OtaChannel::factory()->create(['code' => 'booking_com', 'name' => 'Booking.com', 'channex_code' => 'BookingCom']);
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $property->settings->update(['auto_assign_rooms' => true]);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    $frontDesk = PropertyTestHelper::addStaff($property, DefaultRoleEnum::FrontDesk);

    $channelProperty = ChannelTestHelper::synced($property);
    $pair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    // Block availability (only 1 physical room, book it already via another reservation) AND add a stop_sell restriction.
    $d1 = now()->addDays(2)->toDateString();
    $d2 = now()->addDays(3)->toDateString();
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $d1, 'amount' => '180.00', 'stop_sell' => true]);
    // Omit $d2 rate to verify unpriced channel quote still preserves OTA price!

    // First normal OTA booking consumes physical room 101; second is an OTA sale over capacity.
    Notification::fake();
    Http::fake(['https://channex.test/api/v1/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'ok']])]);

    $store = app(StoreChannelRevision::class);
    $ingest = app(IngestChannelBooking::class);

    $first = $store($channelProperty, sampleChannexRevision('rev-1', 'bk-1', 'new', 'rt-'.$roomType->id, $pair->external_rate_plan_id, [
        'customer' => [
            'name' => 'Support',
            'surname' => 'Test',
            'mail' => 'guest123@guest.booking.com', // valid proxy/subdomain -> wait: booking.com exact domain stripped
        ],
    ]));
    expect($ingest($first)->ok)->toBeTrue();

    // Exact support domain + hotline are stripped cleanly.
    $second = $store($channelProperty, sampleChannexRevision('rev-2', 'bk-2', 'new', 'rt-'.$roomType->id, $pair->external_rate_plan_id, [
        'occupancy' => [],
        'customer' => [
            'name' => 'Bob',
            'surname' => 'Lee',
            'mail' => 'noreply@agoda.com',
            'phone' => '601546000327',
        ],
        'rooms' => [[
            'room_type_id' => 'rt-'.$roomType->id,
            'rate_plan_id' => $pair->external_rate_plan_id,
            'checkin_date' => $d1,
            'checkout_date' => now()->addDays(4)->toDateString(),
            'occupancy' => ['adults' => 4, 'children' => 1, 'infants' => 0, 'ages' => [6]],
            'amount' => '450.00',
        ]],
    ]));

    expect($ingest($second)->ok)->toBeTrue();

    $secondReservation = $second->refresh()->reservation;
    $overCapUnit = $secondReservation->units()->firstOrFail();

    expect($overCapUnit->over_capacity)->toBeTrue()
        ->and($overCapUnit->adults)->toBe(4)
        ->and($overCapUnit->nights()->sum('amount'))->toBe('450.00')
        ->and($secondReservation->booker->email)->toBeNull()
        ->and($secondReservation->booker->phone)->toBeNull()
        ->and($secondReservation->external_reference)->toBe('BDC-bk-2');

    Notification::assertSentTo($owner, ChannelBookingReceived::class, fn (ChannelBookingReceived $n): bool => $n->reservationId === $secondReservation->id && $n->overCapacity === true);
    Notification::assertSentTo($frontDesk, ChannelBookingReceived::class);
});

test('unmapped rate plan uses valid connection fallback and preserves OTA price, otherwise opens actionable alert', function () {
    OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda', 'channex_code' => 'Agoda']);
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    BusinessDate::factory()->for($property)->create(['date' => now()->toDateString(), 'status' => BusinessDateStatus::Open]);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    $agoda = OtaChannel::query()->where('code', 'agoda')->firstOrFail();
    $connection = ChannelConnection::factory()->active()->create([
        'channel_property_id' => $channelProperty->id,
        'ota_channel_id' => $agoda->id,
        'external_channel_id' => 'ch-agoda',
        'unmapped_rate_plan_id' => null,
    ]);

    Http::fake(['https://channex.test/api/v1/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'ok']])]);

    $store = app(StoreChannelRevision::class);
    $ingest = app(IngestChannelBooking::class);

    $unmappedPayload = sampleChannexRevision('rev-unmapped-1', 'bk-unm-1', 'new', 'rt-'.$roomType->id, null, [
        'ota_name' => 'Agoda',
        'channel_id' => 'ch-agoda',
        'rooms' => [[
            'room_type_id' => 'rt-'.$roomType->id,
            'rate_plan_id' => null,
            'meta' => ['rate_plan_code' => 'DYN-999'],
            'checkin_date' => now()->addDays(2)->toDateString(),
            'checkout_date' => now()->addDays(4)->toDateString(),
            'occupancy' => ['adults' => 2, 'children' => 0, 'infants' => 0],
            'amount' => '280.00',
        ]],
    ]);

    // 1. Without fallback: refuses with actionable error + records alert, does not acknowledge.
    $rev = $store($channelProperty, $unmappedPayload);
    $result = $ingest($rev);

    expect($result->ok)->toBeFalse()
        ->and($result->message)->toContain('unmapped OTA rate')
        ->and($rev->refresh()->acknowledged_at)->toBeNull()
        ->and(ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->where('event', ChannelAlertEvent::BookingNotSaved)->open()->count())->toBe(1);

    // 2. Configure valid fallback and retry: saves at OTA price with staff note, acknowledges, and resolves alert.
    $connection->update(['unmapped_rate_plan_id' => $plan->id]);

    $retryResult = $ingest($rev->refresh());
    expect($retryResult->ok)->toBeTrue();

    $rev->refresh();
    expect($rev->acknowledged_at)->not->toBeNull()
        ->and($rev->reservation->units()->firstOrFail()->nights()->sum('amount'))->toBe('280.00')
        ->and($rev->reservation->notes)->toContain('DYN-999')
        ->and(ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->open()->count())->toBe(0);
});

test('dorm multi-guest split, modifications, cancellations, stale revisions, out-of-order refusals, and failed ack retries work safely', function () {
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    BusinessDate::factory()->for($property)->create(['date' => now()->toDateString(), 'status' => BusinessDateStatus::Open]);
    $channelProperty = ChannelTestHelper::synced($property);
    $roomPair = ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    $dorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);
    $dormRoom = Room::factory()->for($property)->for($dorm)->create(['number' => 'D1']);
    Bed::factory()->for($dormRoom)->count(4)->create();
    $dormPlan = RatePlan::factory()->for($property)->perBed()->create(['name' => 'Dorm Bed']);
    $dormPlan->roomTypes()->attach($dorm);
    $dormPair = ChannelTestHelper::mapPair($channelProperty, $dorm, $dormPlan);

    $store = app(StoreChannelRevision::class);
    $ingest = app(IngestChannelBooking::class);

    // Ack fails on first try -> reservation saves, second retry ONLY sends ack without recreating reservation.
    Http::fake([
        'https://channex.test/api/v1/booking_revisions/*/ack' => Http::sequence()
            ->push(['errors' => ['title' => 'Upstream down']], 502)
            ->push(['meta' => ['message' => 'ok']])
            ->push(['meta' => ['message' => 'ok']])
            ->push(['meta' => ['message' => 'ok']])
            ->push(['meta' => ['message' => 'ok']])
            ->push(['meta' => ['message' => 'ok']]),
    ]);

    // Dorm booking with 3 guests splits into 3 bed units with even cent split (100.00 -> 33.34, 33.33, 33.33).
    $dormRev = $store($channelProperty, sampleChannexRevision('rev-dorm', 'bk-dorm', 'new', 'rt-'.$dorm->id, $dormPair->external_rate_plan_id, [
        'amount' => '100.00',
        'rooms' => [[
            'room_type_id' => 'rt-'.$dorm->id,
            'rate_plan_id' => $dormPair->external_rate_plan_id,
            'checkin_date' => now()->addDays(2)->toDateString(),
            'checkout_date' => now()->addDays(3)->toDateString(),
            'occupancy' => ['adults' => 2, 'children' => 1, 'infants' => 0],
            'amount' => '100.00',
        ]],
    ]));

    $firstTry = $ingest($dormRev);
    expect($firstTry->ok)->toBeFalse()
        ->and($dormRev->refresh()->processed_at)->not->toBeNull()
        ->and($dormRev->acknowledged_at)->toBeNull();

    $reservationCountAfterSave = Reservation::query()->count();
    expect($ingest($dormRev)->ok)->toBeTrue()
        ->and(Reservation::query()->count())->toBe($reservationCountAfterSave)
        ->and($dormRev->reservation->units()->count())->toBe(3)
        ->and($dormRev->reservation->units()->get()->map(fn ($u): string => (string) $u->nights()->sum('amount'))->all())->toBe(['33.34', '33.33', '33.33']);

    // Modified -> dates & room change + stale older revision -> superseded without touching reservation, still acknowledged.
    $modRev = $store($channelProperty, sampleChannexRevision('rev-dorm-mod', 'bk-dorm', 'modified', 'rt-'.$roomType->id, $roomPair->external_rate_plan_id, [
        'inserted_at' => '2026-12-14T11:00:00Z',
        'amount' => '400.00',
        'rooms' => [[
            'room_type_id' => 'rt-'.$roomType->id,
            'rate_plan_id' => $roomPair->external_rate_plan_id,
            'checkin_date' => now()->addDays(2)->toDateString(),
            'checkout_date' => now()->addDays(4)->toDateString(),
            'occupancy' => ['adults' => 2, 'children' => 0],
            'amount' => '400.00',
        ]],
    ]));
    expect($ingest($modRev)->ok)->toBeTrue();

    $liveUnits = $dormRev->reservation->units()->where('status', UnitStatus::Confirmed)->get();
    expect($liveUnits)->toHaveCount(1)
        ->and($liveUnits->first()->room_type_id)->toBe($roomType->id)
        ->and($liveUnits->first()->nights()->sum('amount'))->toBe('400.00');

    $staleRev = $store($channelProperty, sampleChannexRevision('rev-dorm-stale', 'bk-dorm', 'modified', 'rt-'.$dorm->id, $dormPair->external_rate_plan_id, [
        'inserted_at' => '2026-12-14T10:30:00Z',
        'amount' => '50.00',
    ]));
    expect($ingest($staleRev)->ok)->toBeTrue()
        ->and($staleRev->refresh()->superseded)->toBeTrue()
        ->and($dormRev->reservation->units()->where('status', UnitStatus::Confirmed)->first()->nights()->sum('amount'))->toBe('400.00');

    // Cancelled -> cancels live units cleanly and sends notification.
    Notification::fake();
    $cancelRev = $store($channelProperty, sampleChannexRevision('rev-dorm-cancel', 'bk-dorm', 'cancelled', 'rt-'.$roomType->id, $roomPair->external_rate_plan_id, [
        'inserted_at' => '2026-12-14T12:00:00Z',
    ]));
    expect($ingest($cancelRev)->ok)->toBeTrue()
        ->and($dormRev->reservation->refresh()->status)->toBe(ReservationStatus::Cancelled);
    Notification::assertSentTo($owner, ChannelBookingCancelled::class);

    // Out-of-order cancel for unknown booking -> refused cleanly without ack.
    $orphan = $store($channelProperty, sampleChannexRevision('rev-orphan', 'bk-unknown', 'cancelled', 'rt-'.$roomType->id, $roomPair->external_rate_plan_id));
    expect($ingest($orphan)->ok)->toBeFalse()
        ->and($orphan->refresh()->acknowledged_at)->toBeNull();
});

test('guest matching never merges when name differs and property isolation prevents cross-property updates', function () {
    OtaChannel::factory()->create(['code' => 'other', 'name' => 'Other', 'channex_code' => null, 'is_other' => true]);

    [$propertyA, $roomTypeA, $planA] = ChannelTestHelper::sellableProperty();
    PropertyTestHelper::addStaff($propertyA, DefaultRoleEnum::Owner);
    $channelA = ChannelTestHelper::synced($propertyA);
    $pairA = ChannelTestHelper::mapPair($channelA, $roomTypeA, $planA);

    [$propertyB, $roomTypeB, $planB] = ChannelTestHelper::sellableProperty();
    PropertyTestHelper::addStaff($propertyB, DefaultRoleEnum::Owner);
    $channelB = ChannelTestHelper::synced($propertyB);
    ChannelTestHelper::mapPair($channelB, $roomTypeB, $planB);

    // Existing guest at Property A with same email but different name -> MUST create a distinct guest.
    $existing = Guest::factory()->for($propertyA)->create([
        'full_name' => 'John Different',
        'email' => 'shared@example.com',
    ]);

    Http::fake(['https://channex.test/api/v1/booking_revisions/*/ack' => Http::response(['meta' => ['message' => 'ok']])]);

    $rev = app(StoreChannelRevision::class)($channelA, sampleChannexRevision('rev-iso', 'bk-shared', 'new', 'rt-'.$roomTypeA->id, $pairA->external_rate_plan_id, [
        'customer' => ['name' => 'Alice', 'surname' => 'SameEmail', 'mail' => 'shared@example.com'],
    ]));
    expect(app(IngestChannelBooking::class)($rev)->ok)->toBeTrue()
        ->and($rev->refresh()->reservation->booker_guest_id)->not->toBe($existing->id);

    // Cross-property cancellation for bk-shared on channelB must NOT cancel channelA's reservation!
    $otherRev = app(StoreChannelRevision::class)($channelB, sampleChannexRevision('rev-iso-b', 'bk-shared', 'cancelled', 'rt-'.$roomTypeB->id, 'rp-other'));
    expect(app(IngestChannelBooking::class)($otherRev)->ok)->toBeFalse()
        ->and($rev->reservation->refresh()->status)->toBe(ReservationStatus::Confirmed);
});
