<?php

declare(strict_types=1);

use App\Actions\BusinessDates\OpenBusinessDate;
use App\Actions\FrontDesk\CheckOutUnit;
use App\Enums\Housekeeping\HousekeepingStay;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Folio\Folio;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Housekeeping\HousekeepingBoardBuilder;
use Carbon\CarbonImmutable;
use Tests\Support\PropertyTestHelper;

test('dorm bed checkout dirties only the departing bed and synchronizes the dorm room summary', function () {
    $this->travelTo('2026-10-16 11:00:00');

    $property = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Owner);
    app(OpenBusinessDate::class)($property, CarbonImmutable::parse('2026-10-16'));

    $dormType = RoomType::factory()->for($property)->create(['sell_unit' => SellUnit::Bed]);
    $dorm = Room::factory()->for($property)->for($dormType)->create(['number' => 'D2']);
    $dorm->status()->update(['status' => HousekeepingStatus::Inspected->value]);

    $bedA = Bed::factory()->for($dorm)->create(['label' => 'A']);
    $bedB = Bed::factory()->for($dorm)->create(['label' => 'B']);
    $bedA->status()->update(['status' => HousekeepingStatus::Inspected->value]);
    $bedB->status()->update(['status' => HousekeepingStatus::Inspected->value]);

    $guest = Guest::factory()->for($property)->create();
    $reservation = Reservation::factory()->for($property)->create(['booker_guest_id' => $guest->id]);
    $unit = ReservationUnit::factory()->for($property)->for($reservation)->for($dormType)->create([
        'status' => UnitStatus::CheckedIn,
        'arrival_date' => '2026-10-15',
        'departure_date' => '2026-10-16',
        'checked_in_at' => '2026-10-15 15:00:00',
    ]);
    UnitNight::factory()->for($unit)->create([
        'date' => '2026-10-15',
        'room_id' => null,
        'bed_id' => $bedA->id,
        'base_amount' => '80.00',
        'amount' => '80.00',
    ]);
    Folio::factory()->for($property)->for($reservation)->create();
    UnitGuest::factory()->for($unit)->for($guest)->create(['is_primary' => true]);

    setPermissionsTeamId($property->id);
    $board = app(HousekeepingBoardBuilder::class)->build($property, $owner);
    $beds = collect($board['rooms'][0]['beds'])->keyBy('bed_id');
    expect($beds[$bedA->id]['stay'])->toBe(HousekeepingStay::DueOut->value)
        ->and($beds[$bedB->id]['stay'])->toBe(HousekeepingStay::Vacant->value);

    $result = app(CheckOutUnit::class)($owner, $unit);

    expect($result->isRefused())->toBeFalse()
        ->and($bedA->status->refresh()->status)->toBe(HousekeepingStatus::Dirty)
        ->and($bedB->status->refresh()->status)->toBe(HousekeepingStatus::Inspected)
        ->and($dorm->status->refresh()->status)->toBe(HousekeepingStatus::Dirty);
});
