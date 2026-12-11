<?php

declare(strict_types=1);

use App\Actions\Rooms\UpdateRoomBlock;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\RoomTestHelper;

/**
 * @return array{0: Property, 1: User, 2: Room, 3: RoomBlock}
 */
function blockInputState(): array
{
    $property = RoomTestHelper::property();
    $owner = RoomTestHelper::owner($property);
    $type = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $type->id, 'number' => '101']);
    $block = RoomBlock::factory()->for($property)->for($room)->create([
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-22',
        'created_by' => $owner->id,
    ]);

    return [$property, $owner, $room, $block];
}

/**
 * @return array<string, mixed>
 */
function blockInputBase(Room $room): array
{
    return [
        'room_ids' => [$room->id],
        'bed_id' => null,
        'reason' => 'maintenance',
        'starts_on' => '2026-10-25',
        'ends_on' => '2026-10-26',
        'notes' => null,
    ];
}

test('a malformed date is a field error and is never parsed', function (string $field, mixed $value) {
    [$property, $owner, $room] = blockInputState();

    $this->actingAs($owner)
        ->postJson(route('rooms.room-blocks.store', ['property' => $property->code]), [
            ...blockInputBase($room),
            $field => $value,
        ])
        ->assertJsonValidationErrors($field);

    expect(RoomBlock::query()->count())->toBe(1);
})->with([
    'start 30 February' => ['starts_on', '2026-02-30'],
    'start text' => ['starts_on', 'abc'],
    'start zeroes' => ['starts_on', '0000-00-00'],
    'start long year' => ['starts_on', '99999-01-01'],
    'start list' => ['starts_on', ['2026-10-20']],
    'end 30 February' => ['ends_on', '2026-02-30'],
    'end text' => ['ends_on', 'abc'],
    'end zeroes' => ['ends_on', '0000-00-00'],
    'end long year' => ['ends_on', '99999-01-01'],
    'end list' => ['ends_on', ['2026-10-20']],
]);

test('no bad value in any block field crashes', function (string $method, string $route, string $field) {
    [$property, $owner, $room, $block] = blockInputState();

    $url = $route === 'update'
        ? route('rooms.room-blocks.update', ['property' => $property->code, 'roomBlock' => $block->id])
        : route('rooms.room-blocks.'.$route, ['property' => $property->code, 'roomBlock' => $block->id]);

    $base = $route === 'end'
        ? ['status' => 'clean']
        : ($route === 'update' ? array_diff_key(blockInputBase($room), array_flip(['room_ids', 'bed_id'])) : blockInputBase($room));

    $bad = [null, 99999999999999999999, ['x'], [['x']], ['x' => 'y'], true, 1.5, '1e99999999', '99999999999999999999', PHP_INT_MAX, -1, "a\nb", "a\0b", str_repeat('é', 40), '1-999999', '0'];
    $this->actingAs($owner);

    foreach ($bad as $value) {
        $response = $method === 'post'
            ? $this->postJson($url, [...$base, $field => $value])
            : $this->putJson($url, [...$base, $field => $value]);

        expect($response->getStatusCode())->toBeLessThan(500, $field.': '.json_encode($value).' '.$response->exception?->getMessage());
    }
})->with([
    'store room ids' => ['post', 'store', 'room_ids'],
    'store bed' => ['post', 'store', 'bed_id'],
    'store reason' => ['post', 'store', 'reason'],
    'store start' => ['post', 'store', 'starts_on'],
    'store end' => ['post', 'store', 'ends_on'],
    'store notes' => ['post', 'store', 'notes'],
    'update reason' => ['put', 'update', 'reason'],
    'update start' => ['put', 'update', 'starts_on'],
    'update end' => ['put', 'update', 'ends_on'],
    'update notes' => ['put', 'update', 'notes'],
    'end status' => ['post', 'end', 'status'],
]);

test('a list where the update needs text is a field error, never a crash', function () {
    [$property, $owner, $room, $block] = blockInputState();

    $this->actingAs($owner)
        ->putJson(route('rooms.room-blocks.update', ['property' => $property->code, 'roomBlock' => $block->id]), [
            'reason' => ['maintenance'],
            'starts_on' => '2026-10-20',
            'ends_on' => '2026-10-22',
            'notes' => ['x'],
        ])
        ->assertJsonValidationErrors(['reason', 'notes']);
});

test('a bed of another room or property is refused in the body', function () {
    [$property, $owner, $room] = blockInputState();
    $otherRoom = Room::factory()->for($property)->create(['room_type_id' => $room->room_type_id]);
    $otherBed = Bed::factory()->for($otherRoom)->create();
    $foreignBed = Bed::factory()->for(Room::factory()->create())->create();

    foreach ([$otherBed, $foreignBed] as $bed) {
        $this->actingAs($owner)
            ->postJson(route('rooms.room-blocks.store', ['property' => $property->code]), [
                ...blockInputBase($room),
                'bed_id' => $bed->id,
            ])
            ->assertJsonValidationErrors('bed_id');
    }

    expect(RoomBlock::query()->count())->toBe(1);
});

test('the block page asks for the property business date in its props', function () {
    [$property, $owner] = blockInputState();

    $this->actingAs($owner)
        ->get(route('rooms.room-blocks.index', ['property' => $property->code]))
        ->assertInertia(fn ($page) => $page
            ->where('today', CarbonImmutable::parse('2026-10-14')->toDateString())
            ->where('maxNights', 365));
});

test('broken text encoding in a form is cleaned instead of crashing', function () {
    [$property, $owner, $room] = blockInputState();
    $this->actingAs($owner);

    $this->post(route('rooms.room-blocks.store', ['property' => $property->code]), [
        ...blockInputBase($room),
        'notes' => "Aircon\xff",
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('rooms.rooms.store', ['property' => $property->code]), [
        'number' => "9\xff",
        'room_type_id' => $room->room_type_id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(RoomBlock::query()->latest('id')->value('notes'))->toBe('Aircon?')
        ->and(Room::query()->latest('id')->value('number'))->toBe('9?');
});

test('editing a block that was just cancelled is refused, not a missing page', function () {
    [$property, $owner, , $block] = blockInputState();
    RoomBlock::query()->whereKey($block->id)->toBase()->delete();

    app(UpdateRoomBlock::class)($property, $owner, $block, [
        'reason' => 'maintenance',
        'starts_on' => '2026-10-20',
        'ends_on' => '2026-10-23',
        'notes' => null,
    ]);
})->throws(ActionRefused::class, 'This block was removed.');
