<?php

declare(strict_types=1);

use App\Actions\Housekeeping\AssignHousekeeper;
use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Rooms\Room;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

test('housekeeping lists and accepts only active staff of this property', function (): void {
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $worker = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $former = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $property->memberships()->where('user_id', $former->id)->update(['deactivated_at' => now()]);
    PropertyTestHelper::addStaff($other, DefaultRoleEnum::Housekeeping, $former);
    $foreign = PropertyTestHelper::addStaff($other);
    $room = Room::factory()->for($property)->create();
    $url = route('housekeeping.rooms.assign', [$property, $room]);
    $this->actingAs($owner)->get(route('housekeeping.index', $property))->assertInertia(fn (Assert $page) => $page
        ->has('staff', 2)->where('staff', fn ($staff): bool => collect($staff)->pluck('id')->contains($worker->id)));
    $this->putJson($url, ['assigned_to' => $worker->id])->assertOk()->assertJsonPath('assigned_to', $worker->id);
    foreach ([$former, $foreign] as $invalid) {
        $this->putJson($url, ['assigned_to' => $invalid->id])->assertUnprocessable()->assertJsonPath('code', 'foreign_housekeeper');
        $this->postJson(route('housekeeping.rooms.bulk', $property), ['room_ids' => [$room->id], 'action' => 'assign', 'assigned_to' => $invalid->id])->assertUnprocessable();
        $this->postJson(route('housekeeping.rooms.cleanings.start', [$property, $room]), ['housekeeper_id' => $invalid->id])->assertUnprocessable();
    }
    expect(app(AssignHousekeeper::class)($owner, $room, $former))->toBe(HousekeepingRefusal::ForeignHousekeeper);
    expect($room->status()->value('assigned_to'))->toBe($worker->id);
    $this->putJson(route('housekeeping.rooms.assign', [$property, Room::factory()->for($other)->create()]), ['assigned_to' => $worker->id])->assertNotFound();
    $finance = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Finance);
    $this->actingAs($finance)->putJson($url, ['assigned_to' => $worker->id])->assertForbidden();
});
