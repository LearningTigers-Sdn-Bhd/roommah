<?php

declare(strict_types=1);

namespace App\Services\Rates\Contracts;

use App\Models\Rates\RatePlan;

/**
 * Answers whether a rate plan, or a pair being unlinked, is still on a channel manager. Owned by Rates so the module
 * never has to know about channels; the channel manager binds its implementation.
 */
interface RatePlanArchiveGuard
{
    /**
     * The refusal, or null when the plan can be archived.
     */
    public function blocker(RatePlan $ratePlan): ?string;

    /**
     * The refusal when unlinking these room types would remove a pair that is on a channel manager, or null.
     *
     * @param  list<int>  $removedRoomTypeIds
     */
    public function unlinkBlocker(RatePlan $ratePlan, array $removedRoomTypeIds): ?string;
}
