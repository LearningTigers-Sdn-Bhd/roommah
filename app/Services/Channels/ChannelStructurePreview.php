<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists what a sync to the channel manager would send, before anything is sent. Read-only, in a fixed number of queries.
 */
final class ChannelStructurePreview
{
    /** The Channex limits per property. The real numbers come back from Channex with the property. */
    public const int MAX_ROOM_TYPES = 20;

    public const int MAX_RATE_PLANS = 200;

    public function __construct(private ChannelCapability $capability) {}

    public function forProperty(Property $property): ChannelStructure
    {
        $roomTypes = $property->roomTypes()
            ->active()
            ->ordered()
            ->withCount(['rooms as active_rooms_count' => static fn ($rooms) => $rooms->active()])
            ->addSelect(['active_beds_count' => Bed::query()
                ->active()
                ->selectRaw('COUNT(*)')
                ->whereHas('room', static fn (Builder $rooms): Builder => $rooms->active()->whereColumn('rooms.room_type_id', 'room_types.id'))])
            ->with(['ratePlans' => static fn ($plans) => $plans->active()->ordered()])
            ->get();
        $pairs = [];

        foreach ($roomTypes as $roomType) {
            foreach ($roomType->ratePlans as $ratePlan) {
                $pairs[] = new ChannelStructurePair($roomType, $ratePlan, $this->capability->forPair($roomType, $ratePlan));
            }
        }

        return new ChannelStructure($pairs, $this->blockedReason($pairs));
    }

    /**
     * @param  list<ChannelStructurePair>  $pairs
     */
    private function blockedReason(array $pairs): ?string
    {
        $structure = new ChannelStructure($pairs);

        if ($structure->ratePlanCount() === 0) {
            return __('Nothing can be sent yet. Every room type and rate plan pair is skipped.');
        }

        if ($structure->roomTypeCount() > self::MAX_ROOM_TYPES) {
            return __('Channex takes at most :max room types per property.', ['max' => self::MAX_ROOM_TYPES]);
        }

        if ($structure->ratePlanCount() > self::MAX_RATE_PLANS) {
            return __('Channex takes at most :max rate plans per property.', ['max' => self::MAX_RATE_PLANS]);
        }

        return null;
    }
}
