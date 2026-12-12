<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetVip
{
    /**
     * Mark the guest as VIP or take the mark off. Returns false when nothing would change or the profile is closed.
     */
    public function __invoke(User $actor, Guest $guest, bool $isVip): bool
    {
        return DB::transaction(static function () use ($actor, $guest, $isVip): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->is_vip === $isVip || $locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return false;
            }

            $locked->is_vip = $isVip;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($isVip ? 'guest.vip_set' : 'guest.vip_removed')
                ->withProperties(['property_id' => $locked->property_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log($isVip ? 'Guest marked VIP' : 'Guest VIP mark removed');

            return true;
        });
    }
}
