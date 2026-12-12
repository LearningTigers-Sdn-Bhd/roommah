<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Guests\GuestName;
use Illuminate\Support\Facades\DB;

final class UpdateGuest
{
    public function __construct(
        private SyncGuestTags $syncGuestTags,
        private GuestName $guestName,
    ) {}

    /**
     * Save the guest's profile fields and tags. Returns false when the guest was merged into another guest
     * or anonymized, because those profiles are closed.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $tagNames
     */
    public function __invoke(?User $actor, Guest $guest, array $attributes, array $tagNames = []): bool
    {
        return DB::transaction(function () use ($actor, $guest, $attributes, $tagNames): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return false;
            }

            $locked->fill($attributes);
            $changed = array_keys($locked->getDirty());
            $locked->name_key = $this->guestName->key($locked->full_name);
            $locked->save();

            ($this->syncGuestTags)($locked, $tagNames);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest.updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'changed' => $changed,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest updated');

            return true;
        });
    }
}
