<?php

declare(strict_types=1);

use App\Enums\Rooms\SellUnit;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Owners\UnitOwnerDirectory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\OwnersTestHelper;

function unitsUrl(string $code, int|string $owner, string $suffix = ''): string
{
    return '/p/'.$code.'/settings/unit-owners/'.$owner.'/units'.$suffix;
}

/**
 * @return array<string, mixed>
 */
function assignment(Room $room, string $from = '2026-03-01', ?string $to = null, string $share = '70'): array
{
    return ['room_id' => $room->id, 'starts_on' => $from, 'ends_on' => $to, 'owner_share_percent' => $share];
}

test('staff assign a room from a date and the share is stored with two decimals', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[0], share: '62.5'))->assertRedirect();

    $contract = RoomOwnerContract::query()->sole();
    expect($contract->owner_share_percent)->toBe('62.50')
        ->and($contract->ends_on)->toBeNull()
        ->and(Activity::query()->where('event', 'unit-owner.room-assigned')->count())->toBe(1);
});

test('shares outside 0 to 100 or with three decimals are refused', function (string $share) {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[0], share: $share))->assertSessionHasErrors('owner_share_percent');
    expect(RoomOwnerContract::query()->count())->toBe(0);
})->with(['-1', '100.01', '70.125', 'abc', '1e99999999']);

test('zero and one hundred percent shares are accepted', function (string $share) {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[0], share: $share))->assertSessionHasNoErrors();
    expect(RoomOwnerContract::query()->count())->toBe(1);
})->with(['0', '100', '100.00']);

test('overlapping windows on one room are refused, including a start inside an open-ended ownership', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $first = OwnersTestHelper::owner($property, 'First');
    $second = OwnersTestHelper::owner($property, 'Second');
    OwnersTestHelper::contract($property, $first, $rooms[0], '2026-03-01', '2026-03-31');

    foreach ([['2026-03-31', null], ['2026-03-15', '2026-04-10'], ['2026-02-01', null], ['2026-03-10', '2026-03-12']] as [$from, $to]) {
        $this->actingAs($staff)->post(unitsUrl($property->code, $second->id), assignment($rooms[0], $from, $to));
    }

    expect(RoomOwnerContract::query()->count())->toBe(1);
});

test('adjacent windows are allowed: the last night belongs to the old owner and the next day to the new one', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $first = OwnersTestHelper::owner($property, 'First');
    $second = OwnersTestHelper::owner($property, 'Second');
    OwnersTestHelper::contract($property, $first, $rooms[0], '2026-01-01', '2026-03-14');

    $this->actingAs($staff)->post(unitsUrl($property->code, $second->id), assignment($rooms[0], '2026-03-15'))->assertSessionHasNoErrors();

    expect(RoomOwnerContract::query()->where('room_id', $rooms[0]->id)->count())->toBe(2);
});

test('a gap between ownerships is allowed and a later ownership may start after it', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-01-01', '2026-01-31');

    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[0], '2026-03-01', '2026-03-31'))->assertSessionHasNoErrors();

    expect(RoomOwnerContract::query()->count())->toBe(2);
});

test('the database itself refuses overlapping windows', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-01-01', null);

    expect(fn () => OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-06-01', '2026-06-30'))->toThrow(QueryException::class);
});

test('one owner may hold several rooms', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);

    foreach ([0, 1, 2] as $index) {
        $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[$index]))->assertSessionHasNoErrors();
    }

    expect($owner->contracts()->count())->toBe(3);
});

test('a room of another property, a bed room type and an archived room or owner are refused', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $foreignRoom = OwnersTestHelper::world(1)['rooms'][0];
    $dorm = Room::factory()->for($property)->for(RoomType::factory()->for($property)->create(['sell_unit' => SellUnit::Bed]))->create();
    $archived = Room::factory()->for($property)->for($rooms[0]->roomType)->archived()->create();

    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($foreignRoom))->assertSessionHasErrors('room_id');
    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($dorm));
    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($archived));

    $owner->forceFill(['archived_at' => now()])->save();
    $this->actingAs($staff)->post(unitsUrl($property->code, $owner->id), assignment($rooms[1]));

    expect(RoomOwnerContract::query()->count())->toBe(0);
});

test('an owner of another property answers 404 and cannot be given a unit', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $foreign = OwnersTestHelper::owner(OwnersTestHelper::world()['property']);

    $this->actingAs($staff)->post(unitsUrl($property->code, $foreign->id), assignment($rooms[0]))->assertNotFound();
    expect(DB::table('room_owner_contracts')->count())->toBe(0);
});

test('ending an ownership sets the last night, refuses an earlier date and an already ended one', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $contract = OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-03-01');
    $url = unitsUrl($property->code, $owner->id, '/'.$contract->id.'/end');

    $this->actingAs($staff)->post($url, ['ends_on' => '2026-02-28']);
    expect($contract->refresh()->ends_on)->toBeNull();

    $this->actingAs($staff)->post($url, ['ends_on' => '2026-03-31'])->assertRedirect();
    expect($contract->refresh()->ends_on->toDateString())->toBe('2026-03-31');

    $this->actingAs($staff)->post($url, ['ends_on' => '2026-04-30']);
    expect($contract->refresh()->ends_on->toDateString())->toBe('2026-03-31');
});

test('ending the contract of another owner through this owner answers 404', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $mine = OwnersTestHelper::owner($property, 'Mine');
    $other = OwnersTestHelper::owner($property, 'Other');
    $contract = OwnersTestHelper::contract($property, $other, $rooms[0]);

    $this->actingAs($staff)->post(unitsUrl($property->code, $mine->id, '/'.$contract->id.'/end'), ['ends_on' => '2026-06-01'])->assertNotFound();
    expect($contract->refresh()->ends_on)->toBeNull();
});

test('the share can be corrected and an unchanged share logs nothing', function () {
    ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $contract = OwnersTestHelper::contract($property, $owner, $rooms[0]);
    $url = unitsUrl($property->code, $owner->id, '/'.$contract->id.'/share');

    $this->actingAs($staff)->put($url, ['owner_share_percent' => '90'])->assertRedirect();
    expect($contract->refresh()->owner_share_percent)->toBe('90.00');

    $before = Activity::query()->count();
    $this->actingAs($staff)->put($url, ['owner_share_percent' => '90.00'])->assertRedirect();
    expect(Activity::query()->count())->toBe($before);
});

test('rooms offered for a new ownership leave out rooms with a running ownership', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    OwnersTestHelper::contract($property, $owner, $rooms[0]);
    OwnersTestHelper::contract($property, $owner, $rooms[1], '2026-01-01', '2026-02-28');

    $numbers = array_map(fn ($room) => $room->number, app(UnitOwnerDirectory::class)->availableRooms($property, now()->toImmutable()->startOfDay()));

    expect($numbers)->toBe(['A-2', 'A-3']);
});

test('a room whose ownership has a last night is offered from the day after it', function () {
    ['property' => $property, 'rooms' => $rooms] = OwnersTestHelper::world();
    $owner = OwnersTestHelper::owner($property);
    $today = now()->toImmutable()->startOfDay();
    OwnersTestHelper::contract($property, $owner, $rooms[0], '2026-01-01', $today->toDateString());
    OwnersTestHelper::contract($property, $owner, $rooms[1], '2026-01-01', $today->subDays(5)->toDateString());

    $options = app(UnitOwnerDirectory::class)->availableRooms($property, $today);

    expect(array_column($options, 'availableFrom', 'number'))->toBe([
        'A-1' => $today->addDay()->toDateString(),
        'A-2' => $today->toDateString(),
        'A-3' => $today->toDateString(),
    ]);
});
