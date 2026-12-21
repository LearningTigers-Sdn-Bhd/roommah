<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use App\Support\SearchPattern;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Past and ended blocks, newest first. History only grows, so it is searched and paged here.
 */
final class RoomBlockHistory
{
    public const int PER_PAGE = 25;

    /**
     * @param  array{search: string, reason: string, group: string}  $filters
     * @return LengthAwarePaginator<int, RoomBlock>
     */
    public function paginate(Property $property, CarbonImmutable $today, array $filters): LengthAwarePaginator
    {
        $query = $property->roomBlocks()->getQuery()
            ->past($today)
            ->with(['room:id,number,room_type_id,room_group_id', 'room.roomType:id,name', 'bed:id,label']);

        if ($filters['reason'] !== '') {
            $query->where('room_blocks.reason', $filters['reason']);
        }

        if ($filters['group'] !== '') {
            $query->whereHas('room', static fn (Builder $room) => $room->where('room_group_id', (int) $filters['group']));
        }

        if ($filters['search'] !== '') {
            $like = SearchPattern::contains($filters['search']);

            $query->where(static function (Builder $query) use ($like): void {
                $query->whereLike('room_blocks.notes', $like)
                    ->orWhereHas('room', static fn (Builder $room) => $room->whereLike('number', $like)
                        ->orWhereHas('roomType', static fn (Builder $type) => $type->whereLike('name', $like)))
                    ->orWhereHas('bed', static fn (Builder $bed) => $bed->whereLike('label', $like));
            });
        }

        return $query->orderByDesc('ends_on')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();
    }
}
