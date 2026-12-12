<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UnblacklistGuest
{
    /**
     * Remove the guest from the blacklist. Returns false when the guest is not blacklisted or the profile is closed.
     */
    public function __invoke(User $actor, Guest $guest): bool
    {
        return DB::transaction(static function () use ($actor, $guest): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->blacklisted_at === null || $locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return false;
            }

            $locked->blacklisted_at = null;
            $locked->blacklist_reason = null;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest.unblacklisted')
                ->withProperties(['property_id' => $locked->property_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest removed from the blacklist');

            return true;
        });
    }
}
