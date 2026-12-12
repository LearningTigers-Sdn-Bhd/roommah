<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BlacklistGuest
{
    /**
     * Blacklist the guest with a reason. Returns false when the guest is already blacklisted or the profile is closed.
     */
    public function __invoke(User $actor, Guest $guest, string $reason): bool
    {
        return DB::transaction(static function () use ($actor, $guest, $reason): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->blacklisted_at !== null || $locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return false;
            }

            $locked->blacklisted_at = now();
            $locked->blacklist_reason = $reason;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest.blacklisted')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reason' => $reason,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest blacklisted');

            return true;
        });
    }
}
