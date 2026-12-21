<?php

declare(strict_types=1);

use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Notifications\Housekeeping\HousekeepingRoomsNotification;
use App\Services\Housekeeping\HousekeepingBoardBuilder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    $this->property = PropertyTestHelper::createProperty(live: true);
    $this->owner = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Owner);
    $this->housekeeper = PropertyTestHelper::addStaff($this->property, DefaultRoleEnum::Housekeeping);
    $type = RoomType::factory()->for($this->property)->create();
    $this->room = Room::factory()->for($this->property)->for($type)->create(['number' => '101']);
    $this->other = Room::factory()->for($this->property)->for($type)->create(['number' => '102']);
    $this->url = '/p/'.$this->property->code.'/housekeeping';
});

test('bulk remark appends and bulk assign sends one message for all rooms', function (): void {
    Notification::fake();
    $this->room->status()->update(['remark' => 'Old']);
    $ids = [$this->room->id, $this->other->id];

    $this->actingAs($this->owner)->postJson($this->url.'/rooms/bulk', ['action' => 'add_remark', 'room_ids' => $ids, 'remark' => 'New'])->assertOk();
    expect($this->room->status->refresh()->remark)->toBe("Old\nNew");

    $this->actingAs($this->owner)->postJson($this->url.'/rooms/bulk', ['action' => 'add_remark', 'room_ids' => $ids])->assertJsonValidationErrors('remark');

    $this->actingAs($this->owner)->postJson($this->url.'/rooms/bulk', ['action' => 'assign', 'room_ids' => $ids, 'assigned_to' => $this->housekeeper->id])->assertOk();
    Notification::assertSentToTimes($this->housekeeper, HousekeepingRoomsNotification::class, 1);
});

test('bulk notes refuse overflow per room without truncating or replacing text', function (): void {
    $old = str_repeat('a', 499);
    $this->room->status()->update(['remark' => $old]);
    $this->actingAs($this->owner)->postJson($this->url.'/rooms/bulk', [
        'action' => 'add_remark', 'room_ids' => [$this->room->id, $this->other->id], 'remark' => 'New',
    ])->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('failed.'.$this->room->id, 'remark_too_long');
    expect($this->room->status->refresh()->remark)->toBe($old)
        ->and($this->other->status->refresh()->remark)->toBe('New');
});

test('open cleanings retain their local start date across midnight', function (): void {
    $this->actingAs($this->owner)->postJson($this->url.'/rooms/'.$this->room->id.'/cleanings', [
        'housekeeper_id' => $this->housekeeper->id, 'started_at' => '2025-01-02 23:30', 'finished_at' => null,
    ])->assertSuccessful();
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('board.rooms.0.cleanings.0.date', '2025-01-02')
        ->where('board.rooms.0.cleanings.0.started_time', '23:30'));
});

test('flagging maintenance tells staff who can block rooms, not the person who flagged', function (): void {
    Notification::fake();

    $this->actingAs($this->housekeeper)->putJson($this->url.'/rooms/'.$this->room->id.'/maintenance', ['value' => true])->assertOk();

    Notification::assertSentTo($this->owner, HousekeepingRoomsNotification::class);
    Notification::assertNotSentTo($this->housekeeper, HousekeepingRoomsNotification::class);
});

test('a priority note is kept while flagged and dropped with the flag', function (): void {
    $put = fn (array $body) => $this->actingAs($this->owner)->putJson($this->url.'/rooms/'.$this->room->id.'/priority', $body)->assertOk();

    $put(['value' => true, 'note' => 'VIP at 2pm']);
    $put(['value' => true]);
    expect($this->room->status->refresh()->priority_note)->toBe('VIP at 2pm');

    $put(['value' => false]);
    expect($this->room->status->refresh()->priority_note)->toBeNull();
});

test('the board sends the dirty reason field and export holds only the picked rooms', function (): void {
    $this->room->status()->update(['status' => HousekeepingStatus::Dirty->value]);

    $this->actingAs($this->owner)->get($this->url)->assertInertia(fn (Assert $page) => $page->has('board.rooms.0.dirty_reason')->has('board.rooms.0.priority_note'));

    $csv = $this->actingAs($this->owner)->get($this->url.'/export?format=csv&room_ids[]='.$this->room->id)->assertOk()->streamedContent();
    expect($csv)->toContain('101')->not->toContain('102');
});

test('print totals and rows cover only the selected rooms', function (): void {
    $this->actingAs($this->owner);
    $board = app(HousekeepingBoardBuilder::class)->build($this->property, $this->owner, [$this->other->id]);
    expect($board['counts']['total'])->toBe(1)
        ->and($board['counts'][$board['rooms'][0]['status']])->toBe(1)
        ->and(array_column($board['rooms'], 'room_id'))->toBe([$this->other->id]);
});

test('foreign rooms reject the whole selection before updates or downloads', function (): void {
    $other = PropertyTestHelper::createProperty(live: true);
    $type = RoomType::factory()->for($other)->create();
    $foreign = Room::factory()->for($other)->for($type)->create();
    $ids = [$this->room->id, $foreign->id];
    $this->actingAs($this->owner)->postJson($this->url.'/rooms/bulk', [
        'action' => 'set_priority', 'room_ids' => $ids,
    ])->assertNotFound();
    expect($this->room->status->refresh()->is_priority)->toBeFalse();
    foreach (['export', 'print.pdf'] as $path) {
        $this->get($this->url.'/'.$path.'?'.http_build_query(['room_ids' => $ids]))->assertNotFound();
    }
});

test('another property cannot be exported', function (): void {
    $stranger = PropertyTestHelper::addStaff(PropertyTestHelper::createProperty(live: true), DefaultRoleEnum::Owner);

    $this->actingAs($stranger)->get($this->url.'/export')->assertNotFound();
});
