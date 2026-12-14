<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\Contracts\RatePlanArchiveGuard;
use App\Services\Rooms\Contracts\RoomTypeArchiveGuard;

/**
 * Knows whether a room type, rate plan or pair is still on the channel manager. Staff cannot archive or unlink it until
 * it is removed there: an archived item that is still bookable on an OTA would be worse than a short wait.
 */
final class ChannelArchiveGuard implements RatePlanArchiveGuard, RoomTypeArchiveGuard
{
    public function blocker(RatePlan $ratePlan): ?string
    {
        return ChannelRatePlanMapping::query()->where('rate_plan_id', $ratePlan->id)->exists()
            ? $this->message($ratePlan->name)
            : null;
    }

    public function unlinkBlocker(RatePlan $ratePlan, array $removedRoomTypeIds): ?string
    {
        return $removedRoomTypeIds !== []
            && ChannelRatePlanMapping::query()->where('rate_plan_id', $ratePlan->id)->whereIn('room_type_id', $removedRoomTypeIds)->exists()
            ? $this->message($ratePlan->name)
            : null;
    }

    public function roomTypeBlocker(RoomType $roomType): ?string
    {
        return ChannelRoomTypeMapping::query()->where('room_type_id', $roomType->id)->exists()
            || ChannelRatePlanMapping::query()->where('room_type_id', $roomType->id)->exists()
            ? $this->message($roomType->name)
            : null;
    }

    private function message(string $name): string
    {
        return __(':name is on the channel manager. Remove it on the Channels tab first.', ['name' => $name]);
    }
}
