<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MergeGuests
{
    /**
     * Profile fields filled from the merged guest when missing on the survivor, then cleared on the merged guest.
     *
     * @var list<string>
     */
    private const array PERSONAL_FIELDS = [
        'email',
        'phone',
        'nationality_code',
        'date_of_birth',
        'gender',
        'preferred_locale',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country_code',
    ];

    /**
     * Merge `$merged` into `$survivor` in one transaction with stable-ID row locks.
     * Returns false without writes if the two are the same guest, belong to different properties,
     * or either one is already merged or anonymized.
     */
    public function __invoke(?User $actor, Guest $survivor, Guest $merged): bool
    {
        if ($survivor->id === $merged->id) {
            return false;
        }

        return DB::transaction(static function () use ($actor, $survivor, $merged): bool {
            $locked = Guest::query()
                ->whereIn('id', [$survivor->id, $merged->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedSurvivor = $locked->get($survivor->id);
            $lockedMerged = $locked->get($merged->id);

            if ($lockedSurvivor === null || $lockedMerged === null || $lockedSurvivor->property_id !== $lockedMerged->property_id) {
                return false;
            }

            if ($lockedSurvivor->merged_into_id !== null || $lockedSurvivor->anonymized_at !== null) {
                return false;
            }

            if ($lockedMerged->merged_into_id !== null || $lockedMerged->anonymized_at !== null) {
                return false;
            }

            $filled = [];

            foreach (self::PERSONAL_FIELDS as $field) {
                if ($lockedSurvivor->getAttribute($field) === null && $lockedMerged->getAttribute($field) !== null) {
                    $lockedSurvivor->setAttribute($field, $lockedMerged->getAttribute($field));
                    $filled[] = $field;
                }
            }

            $vipCarried = $lockedMerged->is_vip && ! $lockedSurvivor->is_vip;
            $blacklistCarried = $lockedMerged->blacklisted_at !== null && $lockedSurvivor->blacklisted_at === null;

            if ($vipCarried) {
                $lockedSurvivor->is_vip = true;
            }

            if ($blacklistCarried) {
                $lockedSurvivor->blacklisted_at = $lockedMerged->blacklisted_at;
                $lockedSurvivor->blacklist_reason = $lockedMerged->blacklist_reason;
            }

            $lockedSurvivor->marketing_consent_at ??= $lockedMerged->marketing_consent_at;

            $notesMoved = GuestNote::query()
                ->where('guest_id', $lockedMerged->id)
                ->update(['guest_id' => $lockedSurvivor->id]);

            $documentsMoved = GuestIdentityDocument::query()
                ->where('property_id', $lockedSurvivor->property_id)
                ->where('guest_id', $lockedMerged->id)
                ->update(['guest_id' => $lockedSurvivor->id]);

            $tagIds = $lockedMerged->tags()->pluck('tags.id')->all();
            $tagsAdded = count($lockedSurvivor->tags()->syncWithoutDetaching($tagIds)['attached']);
            $lockedMerged->tags()->detach();

            $lockedSurvivor->save();

            $lockedMerged->forceFill(array_fill_keys(self::PERSONAL_FIELDS, null))->forceFill([
                'is_vip' => false,
                'blacklisted_at' => null,
                'blacklist_reason' => null,
                'marketing_consent_at' => null,
                'merged_into_id' => $lockedSurvivor->id,
            ])->save();

            Guest::query()
                ->where('property_id', $lockedSurvivor->property_id)
                ->where('merged_into_id', $lockedMerged->id)
                ->update(['merged_into_id' => $lockedSurvivor->id]);

            activity()
                ->performedOn($lockedSurvivor)
                ->causedBy($actor)
                ->event('guest.merged')
                ->withProperties([
                    'property_id' => $lockedSurvivor->property_id,
                    'merged_guest_id' => $lockedMerged->id,
                    'notes_moved' => $notesMoved,
                    'documents_moved' => $documentsMoved,
                    'tags_added' => $tagsAdded,
                    'fields_filled' => $filled,
                    'vip_carried' => $vipCarried,
                    'blacklist_carried' => $blacklistCarried,
                ])
                ->tap(static function (Activity $activity) use ($lockedSurvivor): void {
                    $activity->property_id = $lockedSurvivor->property_id;
                })
                ->log('Guests merged');

            return true;
        });
    }
}
