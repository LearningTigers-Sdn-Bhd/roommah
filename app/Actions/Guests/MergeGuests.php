<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Guests\Contracts\GuestMergeRepoint;
use Illuminate\Support\Facades\DB;

final class MergeGuests
{
    public function __construct(
        private GuestMergeRepoint $mergeRepoint,
    ) {}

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

        return DB::transaction(function () use ($actor, $survivor, $merged): bool {
            $locked = Guest::query()
                ->where('property_id', $survivor->property_id)
                ->whereIn('id', [$survivor->id, $merged->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lockedSurvivor = $locked->get($survivor->id);
            $lockedMerged = $locked->get($merged->id);

            if ($lockedSurvivor === null || $lockedMerged === null) {
                return false;
            }

            if ($this->isClosed($lockedSurvivor) || $this->isClosed($lockedMerged)) {
                return false;
            }

            $profileChanges = $this->carryProfile($lockedSurvivor, $lockedMerged);
            $moved = $this->moveReferences($lockedSurvivor, $lockedMerged);
            $lockedSurvivor->save();

            $this->markMerged($lockedSurvivor, $lockedMerged);

            activity()
                ->performedOn($lockedSurvivor)
                ->causedBy($actor)
                ->event('guest.merged')
                ->withProperties([
                    'property_id' => $lockedSurvivor->property_id,
                    'merged_guest_id' => $lockedMerged->id,
                    ...$moved,
                    ...$profileChanges,
                ])
                ->tap(static function (Activity $activity) use ($lockedSurvivor): void {
                    $activity->property_id = $lockedSurvivor->property_id;
                })
                ->log('Guests merged');

            return true;
        });
    }

    private function isClosed(Guest $guest): bool
    {
        return $guest->anonymized_at !== null || $guest->merged_into_id !== null;
    }

    /** @return array{fields_filled: list<string>, vip_carried: bool, blacklist_carried: bool} */
    private function carryProfile(Guest $lockedSurvivor, Guest $lockedMerged): array
    {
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

        return ['fields_filled' => $filled, 'vip_carried' => $vipCarried, 'blacklist_carried' => $blacklistCarried];
    }

    /** @return array{notes_moved: int, documents_moved: int, tags_added: int, reservations_moved: int, unit_guests_moved: int, unit_guest_duplicates_removed: int, folios_moved: int} */
    private function moveReferences(Guest $lockedSurvivor, Guest $lockedMerged): array
    {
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

        $repointed = $this->mergeRepoint->repoint($lockedSurvivor, $lockedMerged);

        return [
            'notes_moved' => $notesMoved,
            'documents_moved' => $documentsMoved,
            'tags_added' => $tagsAdded,
            ...$repointed,
        ];
    }

    private function markMerged(Guest $lockedSurvivor, Guest $lockedMerged): void
    {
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
    }
}
