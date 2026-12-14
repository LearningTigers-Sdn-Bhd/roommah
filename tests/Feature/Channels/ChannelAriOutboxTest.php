<?php

declare(strict_types=1);

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\CheckInWalkIn;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\FrontDesk\MoveUnit;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Actions\Rates\SaveRateCalendarChanges;
use App\Actions\Rates\SaveRatePlanChildPrices;
use App\Actions\Rates\SaveRatePlanDerivation;
use App\Actions\Rates\SaveRates;
use App\Actions\Reservations\CreateBooking;
use App\Actions\Rooms\ArchiveBed;
use App\Actions\Rooms\ArchiveRoom;
use App\Actions\Rooms\CancelRoomBlock;
use App\Actions\Rooms\CreateBed;
use App\Actions\Rooms\CreateRoom;
use App\Actions\Rooms\CreateRoomBlock;
use App\Actions\Rooms\EndRoomBlock;
use App\Actions\Rooms\RestoreRoom;
use App\Actions\Rooms\UpdateRoom;
use App\Actions\Rooms\UpdateRoomBlock;
use App\Data\FrontDesk\WalkInCollectData;
use App\Data\Rates\RateRestrictionsData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\Channels\AriChangeKind;
use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Rates\RateDerivation;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Staff\DefaultRoleEnum;
use App\Events\Availability\InventoryChanged;
use App\Exceptions\ActionRefused;
use App\Jobs\Channels\FlushChannelAriJob;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Channels\ChannelAriChange;
use App\Models\Channels\ChannelProperty;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\BookingSource;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ChannelTestHelper;
use Tests\Support\PropertyTestHelper;

function ariOutboxSetup(): array
{
    [$property, $roomType, $plan] = ChannelTestHelper::sellableProperty();
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    BusinessDate::factory()->for($property)->create(['date' => now()->toDateString(), 'status' => BusinessDateStatus::Open]);
    $channelProperty = ChannelTestHelper::synced($property);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $plan);

    return [$property, $owner, $roomType, $plan, $channelProperty];
}

test('saving rates, derivations, and child prices writes outbox rows for mapped pairs and merges adjacent ranges', function () {
    Queue::fake();
    [$property, $owner, $roomType, $plan, $channelProperty] = ariOutboxSetup();
    $derived = RatePlan::factory()->for($property)->derivedFrom($plan, RateDerivation::Percent, '-10.00')->create(['name' => 'Member']);
    $derived->roomTypes()->attach($roomType);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $derived);

    $d1 = now()->addDays(2)->toDateString();
    $d2 = now()->addDays(3)->toDateString();
    $d3 = now()->addDays(4)->toDateString();

    app(SaveRates::class)(
        $owner,
        $plan,
        $d1,
        $d2,
        [['room_type_id' => $roomType->id, 'days' => array_fill_keys(range(1, 7), ['amount' => '180.00', 'occupancy' => []])]],
    );
    app(SaveRates::class)(
        $owner,
        $plan,
        $d3,
        $d3,
        [['room_type_id' => $roomType->id, 'days' => array_fill_keys(range(1, 7), ['amount' => '190.00', 'occupancy' => []])]],
    );

    $parentRow = ChannelAriChange::query()
        ->where('channel_property_id', $channelProperty->id)
        ->where('rate_plan_id', $plan->id)
        ->sole();
    $derivedRow = ChannelAriChange::query()
        ->where('channel_property_id', $channelProperty->id)
        ->where('rate_plan_id', $derived->id)
        ->sole();

    expect($parentRow->date_from->toDateString())->toBe($d1)
        ->and($parentRow->date_to->toDateString())->toBe($d3)
        ->and($derivedRow->date_from->toDateString())->toBe($d1)
        ->and($derivedRow->date_to->toDateString())->toBe($d3);

    Queue::assertPushed(FlushChannelAriJob::class);

    $perGuest = RatePlan::factory()->for($property)->perGuest()->create(['name' => 'PerGuest']);
    $perGuest->roomTypes()->attach($roomType);
    ChannelTestHelper::mapPair($channelProperty, $roomType, $perGuest);
    $ageGroups = $property->ageGroups()->get();
    $pricesPayload = [];

    foreach ($ageGroups as $ageGroup) {
        $perGuest->childPrices()->create(['property_age_group_id' => $ageGroup->id, 'pricing' => 'free', 'value' => null]);
        $pricesPayload[] = [
            'property_age_group_id' => $ageGroup->id,
            'pricing' => 'fixed',
            'value' => '30.00',
        ];
    }

    app(SaveRatePlanChildPrices::class)($owner, $perGuest, $pricesPayload);

    expect(ChannelAriChange::query()->where('rate_plan_id', $perGuest->id)->exists())->toBeTrue();

    app(SaveRatePlanDerivation::class)($owner, $derived, null);

    expect(ChannelAriChange::query()->where('rate_plan_id', $derived->id)->count())->toBe(1);
});

test('rolled back writes leave zero outbox changes and dispatch no flush job', function () {
    $queued = ChannelTestHelper::recordQueuedJobs();
    [$property, $owner, $roomType, $plan, $channelProperty] = ariOutboxSetup();
    $derived = RatePlan::factory()->for($property)->derivedFrom($plan, RateDerivation::Percent, '-10.00')->create(['name' => 'Derived']);
    $derived->roomTypes()->attach($roomType);
    $today = now()->toDateString();
    $tomorrow = now()->addDay()->toDateString();

    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => $today, 'amount' => '150.00']);

    expect(fn () => app(SaveRateCalendarChanges::class)($owner, $property, [
        ['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => $today, 'amount' => '250.00', 'occupancy' => [], 'restrictions' => new RateRestrictionsData],
        ['rate_plan_id' => $derived->id, 'room_type_id' => $roomType->id, 'date' => $today, 'amount' => '100.00', 'occupancy' => [], 'restrictions' => new RateRestrictionsData],
    ]))->toThrow(ActionRefused::class);

    $source = BookingSource::factory()->for($property)->create();
    $method = PaymentMethod::factory()->for($property)->create();
    $walkIn = app(CheckInWalkIn::class)(
        $owner,
        $property,
        new NewBookingData(
            bookingSource: $source,
            guests: [new NewBookingGuestData(profile: ['full_name' => 'Walk In Guest'], unitIndex: 0)],
            units: [new NewUnitData($roomType->id, $plan->id, now()->startOfDay(), now()->addDay()->startOfDay())],
        ),
        new WalkInCollectData(roomCharges: true, deposit: false, paymentMethodId: $method->id, reference: null, expectedTotal: '9999.00'),
    );

    expect($walkIn->amountChanged)->toBeTrue();

    try {
        DB::transaction(function () use ($property, $roomType, $today, $tomorrow): void {
            event(new InventoryChanged($property->id, $today, $tomorrow, $roomType->id));

            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(ChannelAriChange::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(0)
        ->and($queued->getArrayCopy())->toBe([]);

    DB::transaction(fn () => event(new InventoryChanged($property->id, $today, $tomorrow, $roomType->id)));

    expect(ChannelAriChange::query()->where('channel_property_id', $channelProperty->id)->count())->toBe(1)
        ->and($queued->getArrayCopy())->toBe([FlushChannelAriJob::class]);
});

test('room, bed, room block, reservation, and shared inventory writes record affected availability nights', function () {
    Queue::fake();
    [$property, $owner, $roomType, $plan, $channelProperty] = ariOutboxSetup();
    $otherRoomType = RoomType::factory()->for($property)->create(['name' => 'Twin', 'max_adults' => 2, 'base_occupancy' => 2]);
    $plan->roomTypes()->attach($otherRoomType);
    ChannelTestHelper::mapPair($channelProperty, $otherRoomType, $plan);

    $dorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);
    $dormRoom = Room::factory()->for($property)->for($dorm)->create(['number' => 'D1']);
    $dormPlan = RatePlan::factory()->for($property)->perBed()->create(['name' => 'Bed']);
    $dormPlan->roomTypes()->attach($dorm);
    ChannelTestHelper::mapPair($channelProperty, $dorm, $dormPlan);

    $room2 = app(CreateRoom::class)($property, $owner, ['room_type_id' => $roomType->id, 'number' => '102']);
    app(UpdateRoom::class)($owner, $room2, ['room_type_id' => $otherRoomType->id]);
    app(ArchiveRoom::class)($property, $owner, $room2);
    app(RestoreRoom::class)($property, $owner, $room2->refresh());

    $bed = app(CreateBed::class)($property, $owner, $dormRoom, ['label' => 'B1']);
    app(ArchiveBed::class)($property, $owner, $dormRoom, $bed);

    $d1 = now()->addDays(5)->toDateString();
    $d2 = now()->addDays(7)->toDateString();
    $d3 = now()->addDays(9)->toDateString();
    $block = app(CreateRoomBlock::class)($property, $owner, $room2, null, [
        'reason' => RoomBlockReason::Maintenance->value,
        'starts_on' => $d1,
        'ends_on' => $d2,
    ]);
    app(UpdateRoomBlock::class)($property, $owner, $block, [
        'reason' => RoomBlockReason::Maintenance->value,
        'starts_on' => $d1,
        'ends_on' => $d3,
    ]);
    app(CancelRoomBlock::class)($property, $owner, $block->refresh());

    $activeBlock = app(CreateRoomBlock::class)($property, $owner, $room2, null, [
        'reason' => RoomBlockReason::Maintenance->value,
        'starts_on' => now()->toDateString(),
        'ends_on' => now()->addDays(2)->toDateString(),
    ]);
    app(EndRoomBlock::class)($property, $owner, $activeBlock, HousekeepingStatus::Clean);

    expect(ChannelAriChange::query()->where('room_type_id', $roomType->id)->where('kind', AriChangeKind::Availability)->exists())->toBeTrue()
        ->and(ChannelAriChange::query()->where('room_type_id', $otherRoomType->id)->where('kind', AriChangeKind::Availability)->exists())->toBeTrue()
        ->and(ChannelAriChange::query()->where('room_type_id', $dorm->id)->where('kind', AriChangeKind::Availability)->exists())->toBeTrue();

    ChannelAriChange::query()->delete();

    // Shared InventoryChanged contract (used by Phase 16 holds)
    event(new InventoryChanged($property->id, now()->addDays(10)->toDateString(), now()->addDays(12)->toDateString(), $roomType->id));

    $holdOutbox = ChannelAriChange::query()->where('room_type_id', $roomType->id)->sole();
    expect($holdOutbox->date_from->toDateString())->toBe(now()->addDays(10)->toDateString())
        ->and($holdOutbox->date_to->toDateString())->toBe(now()->addDays(12)->toDateString())
        ->and($holdOutbox->rate_plan_id)->toBeNull()
        ->and($holdOutbox->kind)->toBe(AriChangeKind::Availability);

    ChannelAriChange::query()->delete();

    // Reservation lifecycle writes
    $source = BookingSource::factory()->for($property)->create();
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => now()->addDays(15)->toDateString(), 'amount' => '150.00']);
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => now()->addDays(16)->toDateString(), 'amount' => '150.00']);
    Rate::factory()->forPlanAndRoom($plan, $roomType)->create(['date' => now()->addDays(17)->toDateString(), 'amount' => '150.00']);
    Rate::factory()->forPlanAndRoom($plan, $otherRoomType)->create(['date' => now()->addDays(15)->toDateString(), 'amount' => '150.00']);
    Rate::factory()->forPlanAndRoom($plan, $otherRoomType)->create(['date' => now()->addDays(16)->toDateString(), 'amount' => '150.00']);
    Rate::factory()->forPlanAndRoom($plan, $otherRoomType)->create(['date' => now()->addDays(17)->toDateString(), 'amount' => '150.00']);

    $booking = app(CreateBooking::class)(
        $owner,
        $property,
        new NewBookingData(
            bookingSource: $source,
            guests: [new NewBookingGuestData(profile: ['full_name' => 'Alice'], unitIndex: 0)],
            units: [new NewUnitData($roomType->id, $plan->id, now()->addDays(15)->startOfDay(), now()->addDays(17)->startOfDay())],
        ),
    );
    $unit = $booking->reservation->units()->sole();

    $bookedChange = ChannelAriChange::query()->where('room_type_id', $roomType->id)->sole();
    expect($bookedChange->date_from->toDateString())->toBe(now()->addDays(15)->toDateString())
        ->and($bookedChange->date_to->toDateString())->toBe(now()->addDays(16)->toDateString());

    app(ChangeUnitDates::class)($owner, $unit, now()->addDays(16)->startOfDay(), now()->addDays(18)->startOfDay());
    app(MoveUnit::class)($owner, $unit->refresh(), $room2, now()->addDays(16)->startOfDay(), 'Upgrade');
    app(CancelUnit::class)($owner, $unit->refresh(), doNotCharge: true, reason: 'Guest cancelled');
    app(ReinstateUnit::class)($owner, $unit->refresh(), 'Guest returned');
    app(MarkNoShow::class)($owner, $unit->refresh(), doNotCharge: true, reason: 'No show');

    expect(ChannelAriChange::query()->where('room_type_id', $otherRoomType->id)->where('kind', AriChangeKind::Availability)->exists())->toBeTrue();
});

test('a paused property still records outbox changes without queueing a flush and past dates are ignored', function () {
    Queue::fake();
    [$property, , $roomType] = ariOutboxSetup();
    $channelProperty = ChannelProperty::query()->where('property_id', $property->id)->firstOrFail();
    $channelProperty->update(['status' => ChannelPropertyStatus::Paused]);

    event(new InventoryChanged($property->id, now()->subDays(5)->toDateString(), now()->subDays(2)->toDateString(), $roomType->id));
    expect(ChannelAriChange::query()->count())->toBe(0);

    event(new InventoryChanged($property->id, now()->addDay()->toDateString(), now()->addDays(2)->toDateString(), $roomType->id));
    expect(ChannelAriChange::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});
