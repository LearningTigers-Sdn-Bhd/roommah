<?php

declare(strict_types=1);

use App\Actions\Owners\AssignRoomOwner;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\AuditRace;
use Tests\Support\OwnersTestHelper;

test('two staff assigning overlapping windows to one room create exactly one ownership', function () {
    AuditRace::isolated(static function (): void {
        ['property' => $property, 'staff' => $staff, 'rooms' => $rooms] = OwnersTestHelper::world(1);
        $owners = [OwnersTestHelper::owner($property, 'One')->id, OwnersTestHelper::owner($property, 'Two')->id];
        [$propertyId, $staffId, $roomId] = [$property->id, $staff->id, $rooms[0]->id];

        $results = AuditRace::run(static function (int $worker) use ($propertyId, $staffId, $roomId, $owners): string {
            $contract = app(AssignRoomOwner::class)(
                Property::query()->findOrFail($propertyId),
                User::query()->findOrFail($staffId),
                UnitOwner::query()->findOrFail($owners[$worker]),
                Room::query()->findOrFail($roomId),
                CarbonImmutable::parse('2026-05-01'),
                '70',
            );

            return 'created:'.$contract->id;
        }, atTransaction: true);

        sort($results);
        expect($results[0])->toStartWith('created:')->and($results[1])->toBe('refused:ownership_overlap')
            ->and(RoomOwnerContract::query()->where('room_id', $roomId)->count())->toBe(1);
    });
});
