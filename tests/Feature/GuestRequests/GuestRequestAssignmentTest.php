<?php

declare(strict_types=1);

use App\Enums\GuestRequests\GuestRequestRefusal;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\GuestRequests\GuestRequest;
use App\Models\Rooms\Room;
use App\Models\Staff\PropertyMembership;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PropertyTestHelper;

test('only active staff at this property can be assigned and invalid choices give the same 422', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $other = PropertyTestHelper::createProperty(live: true);
    $owner = PropertyTestHelper::addStaff($property);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $foreign = PropertyTestHelper::addStaff($other);
    $former = PropertyTestHelper::addStaff($other, DefaultRoleEnum::Housekeeping);
    PropertyMembership::factory()->for($property)->for($former)->deactivated()->create();
    $room = Room::factory()->for($property)->create();
    $request = GuestRequest::factory()->for($property)->for($room)->create();
    $url = route('guest-requests.assign', [$property, $request]);

    $this->actingAs($housekeeper)->putJson($url, ['assigned_to' => $housekeeper->id])->assertForbidden();
    $this->actingAs($foreign)->putJson(route('guest-requests.assign', [$other, $request]), ['assigned_to' => $foreign->id])->assertNotFound();
    $this->actingAs($owner)->putJson($url, ['assigned_to' => $housekeeper->id])
        ->assertOk()->assertJsonPath('request.assignee_name', $housekeeper->name);

    Notification::fake();
    foreach ([$former->id, $foreign->id, PHP_INT_MAX] as $id) {
        $this->putJson($url, ['assigned_to' => $id])->assertUnprocessable()->assertExactJson([
            'code' => GuestRequestRefusal::AssigneeNotAllowed->value,
            'error' => GuestRequestRefusal::AssigneeNotAllowed->message(),
        ]);
    }
    Notification::assertNothingSent();
    expect($request->refresh()->assigned_to)->toBe($housekeeper->id);

    $this->putJson($url, ['assigned_to' => null])->assertOk()->assertJsonPath('request.assigned_to', null);
    expect($request->refresh()->assigned_to)->toBeNull();
});
