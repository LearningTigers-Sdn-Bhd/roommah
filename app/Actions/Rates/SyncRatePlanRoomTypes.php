<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Events\Rates\RatePlanStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\Contracts\RatePlanArchiveGuard;
use App\Services\Rates\RatePlanCoverage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SyncRatePlanRoomTypes
{
    public function __construct(
        private RatePlanCoverage $coverage,
        private RatePlanArchiveGuard $channelGuard,
    ) {}

    /**
     * Set which active room types the plan sells. Links to archived room types are left alone.
     *
     * @param  list<int>  $roomTypeIds
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $roomTypeIds): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $roomTypeIds): bool {
            Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before editing.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            $wanted = array_values(array_unique(array_map(intval(...), $roomTypeIds)));
            $eligible = $this->coverage->sellableRoomTypeIds($locked->property_id, $locked->pricing_basis);

            if (array_diff($wanted, $eligible) !== []) {
                throw ActionRefused::because(
                    __('This plan cannot sell one of the chosen room types.'),
                    'room_types_ineligible',
                );
            }

            $coverageMessage = $this->coverage->message($locked, $wanted);

            if ($coverageMessage !== null) {
                throw ActionRefused::because($coverageMessage, 'room_type_stranded');
            }

            $current = $locked->roomTypes()->active()->pluck('room_types.id')->all();
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));

            if ($removed !== []) {
                $channelMessage = $this->channelGuard->unlinkBlocker($locked, $removed);

                if ($channelMessage !== null) {
                    throw ActionRefused::because($channelMessage, 'room_type_on_channel');
                }

                $followerConflict = $this->followerConflictMessage($locked, $removed);

                if ($followerConflict !== null) {
                    throw ActionRefused::because($followerConflict, 'follower_uses_room_type');
                }
            }

            if ($locked->parent_rate_plan_id !== null && $added !== []) {
                $parent = RatePlan::query()->findOrFail($locked->parent_rate_plan_id);
                $parentRoomTypes = $parent->roomTypes()->pluck('room_types.id')->all();

                if (array_diff($added, $parentRoomTypes) !== []) {
                    throw ActionRefused::because(
                        __('This plan can sell only the room types of :parent, the plan it follows.', ['parent' => $parent->name]),
                        'parent_missing_room_type',
                    );
                }
            }

            if ($added === [] && $removed === []) {
                return false;
            }

            if ($added !== []) {
                $locked->roomTypes()->attach($added);
            }

            if ($removed !== []) {
                $locked->roomTypes()->detach($removed);
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.room_types_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'added' => $added,
                    'removed' => $removed,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan room types updated');

            RatePlanStructureChanged::dispatch($locked->property_id);

            return true;
        });
    }

    /**
     * @param  list<int>  $removedIds
     */
    private function followerConflictMessage(RatePlan $ratePlan, array $removedIds): ?string
    {
        $followers = $ratePlan->derivedPlans()
            ->active()
            ->whereHas('roomTypes', static fn ($query) => $query->whereIn('room_types.id', $removedIds))
            ->with(['roomTypes' => static fn ($query) => $query->whereIn('room_types.id', $removedIds)->ordered()])
            ->ordered()
            ->get();

        if ($followers->isEmpty()) {
            return null;
        }

        $first = $followers->first();
        $roomNames = $first->roomTypes->pluck('name')->all();
        $followerNames = $followers->pluck('name')->all();

        return __(':followers follow this plan for :rooms.', [
            'followers' => Arr::join($followerNames, ', ', __(' and ')),
            'rooms' => Arr::join($roomNames, ', ', __(' and ')),
        ]);
    }
}
