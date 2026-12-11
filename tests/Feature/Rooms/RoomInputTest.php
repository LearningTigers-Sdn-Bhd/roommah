<?php

declare(strict_types=1);

use App\Actions\Rooms\CreateRoom;
use App\Exceptions\ActionRefused;
use App\Features\BedRoomTypes;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\RoomTestHelper;

/**
 * @return array{Property, User, RoomType}
 */
function dormWithOwner(): array
{
    $property = RoomTestHelper::property();
    Feature::for($property)->activate(BedRoomTypes::class);
    $type = RoomType::factory()->for($property)->bed()->create();

    return [$property, RoomTestHelper::owner($property), $type];
}

test('generating beds next to a label with a very long number is refused, not a crash', function () {
    [$property, $owner, $type] = dormWithOwner();
    $room = Room::factory()->for($property)->for($type)->create();
    Bed::factory()->for($room)->create(['label' => 'A'.str_repeat('9', 25)]);

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 2, 'room_ids' => [$room->id]])
        ->assertRedirect();

    expect($room->beds()->pluck('label')->all())->toContain('A1', 'A2');
});

test('a prefix with an accent continues after its own numbers in any case', function () {
    [$property, $owner, $type] = dormWithOwner();
    $room = Room::factory()->for($property)->for($type)->create();
    Bed::factory()->for($room)->create(['label' => 'ä1']);

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 1, 'prefix' => 'Ä', 'room_ids' => [$room->id]]);

    expect($room->beds()->pluck('label')->all())->toContain('Ä2');
});

test('floors that would make the same number twice are a field error', function () {
    [$property, $owner, $type] = dormWithOwner();

    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.generate.preview', ['property' => $property->code]), [
            'mode' => 'floors', 'room_type_id' => $type->id, 'floor_from' => 1, 'floor_to' => 11, 'room_from' => '1', 'room_to' => '11',
        ])
        ->assertJsonValidationErrors('room_to');
});

test('the largest bed run saves in batches', function () {
    [$property, $owner, $type] = dormWithOwner();
    $rooms = Room::factory()->for($property)->for($type)->count(200)->create();
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $this->actingAs($owner)
        ->postJson(route('rooms.rooms.beds.generate', ['property' => $property->code]), ['count' => 50, 'room_ids' => $rooms->modelKeys()])
        ->assertRedirect();

    expect(Bed::query()->count())->toBe(10000)->and($queries)->toBeLessThan(100);
});

test('a group deleted while rooms are saved is a refusal, not a crash', function () {
    [$property, $owner, $type] = dormWithOwner();
    $group = RoomGroup::factory()->for($property)->create();
    $group->delete();

    expect(fn () => app(CreateRoom::class)($property, $owner, ['number' => '1', 'room_type_id' => $type->id, 'room_group_id' => $group->id]))
        ->toThrow(ActionRefused::class);
});

test('no bad value in any field crashes', function (string $route, array $base) {
    [$property, $owner, $type] = dormWithOwner();
    $room = Room::factory()->for($property)->for($type)->create();
    $base = array_map(fn ($value) => match ($value) {
        '@type' => $type->id,
        '@rooms' => [$room->id],
        default => $value,
    }, $base);
    $bad = [null, ['x'], [['x']], ['x' => 'y'], true, 1.5, '1e99999999', '99999999999999999999', PHP_INT_MAX, -1, "a\nb", "a\0b", str_repeat('é', 40), '1-999999', '0'];
    $url = route('rooms.'.$route, ['property' => $property->code, ...(str_contains($route, 'beds.store') ? ['room' => $room->id] : [])]);
    $this->actingAs($owner);

    foreach (array_keys($base) as $field) {
        foreach ($bad as $value) {
            $response = $this->postJson($url, [...$base, $field => $value]);

            expect($response->getStatusCode())->toBeLessThan(500, $field.': '.json_encode($value).' '.$response->exception?->getMessage());
        }
    }
})->with([
    'room' => ['rooms.store', ['number' => 'N', 'print_label' => 'A', 'room_type_id' => '@type', 'room_group_id' => null]],
    'list' => ['rooms.generate', ['mode' => 'list', 'list' => '1-3', 'room_type_id' => '@type', 'room_group_id' => null]],
    'floors' => ['rooms.generate.preview', ['mode' => 'floors', 'room_type_id' => '@type', 'floor_from' => 1, 'floor_to' => 2, 'room_from' => '01', 'room_to' => '02']],
    'change type' => ['rooms.change-type', ['room_ids' => '@rooms', 'room_type_id' => '@type']],
    'bed' => ['rooms.beds.store', ['label' => 'A1']],
    'beds' => ['rooms.beds.generate', ['count' => 1, 'prefix' => 'A', 'room_ids' => '@rooms']],
    'group' => ['room-groups.store', ['name' => 'G']],
    'archive' => ['rooms.archive-many', ['room_ids' => '@rooms']],
]);
