<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Guests\Contracts\GuestPrivacyGuard;
use App\Services\Guests\GuestName;
use Illuminate\Support\Facades\DB;

final class AnonymizeGuest
{
    /**
     * Profile fields cleared on anonymization.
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
        'blacklisted_at',
        'blacklist_reason',
        'marketing_consent_at',
    ];

    public function __construct(
        private GuestName $guestName,
        private IdentityScanStorage $scanStorage,
        private GuestPrivacyGuard $privacyGuard,
    ) {}

    /**
     * Permanently remove a guest's personal data while keeping the record ID, property,
     * creation timestamp, and historical references intact.
     * Also scrubs personal names on merged aliases and blacklist reasons in earlier activity logs.
     *
     * Returns false without writes if the guest is already anonymized or was merged into another guest.
     */
    public function __invoke(User $actor, Guest $guest): bool
    {
        return DB::transaction(function () use ($actor, $guest): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->anonymized_at !== null || $locked->merged_into_id !== null) {
                return false;
            }

            if ($this->privacyGuard->isInHouse($locked) || $this->privacyGuard->hasOpenBalance($locked)) {
                return false;
            }

            $documentsRemoved = $this->removeDocuments($locked);
            $notesRemoved = $locked->notes()->delete();
            $locked->tags()->detach();

            $placeholderName = __('Archived User #:id', ['id' => $locked->id]);

            $locked->forceFill(array_fill_keys(self::PERSONAL_FIELDS, null))->forceFill([
                'full_name' => $placeholderName,
                'name_key' => $this->guestName->key($placeholderName),
                'is_vip' => false,
                'anonymized_at' => now(),
            ])->save();

            $subjectIds = $this->scrubAliases($locked);
            $this->scrubActivityEntries($locked->getMorphClass(), $subjectIds);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('guest.anonymized')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'notes_removed' => $notesRemoved,
                    'documents_removed' => $documentsRemoved,
                    'aliases_scrubbed' => count($subjectIds) - 1,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest anonymized');

            return true;
        });
    }

    /**
     * Remove free-text blacklist reasons from earlier activity entries on the guest and its merged aliases.
     *
     * @param  list<int>  $subjectIds
     */
    private function scrubActivityEntries(string $morphClass, array $subjectIds): void
    {
        Activity::query()
            ->where('subject_type', $morphClass)
            ->whereIn('subject_id', $subjectIds)
            ->get()
            ->each(static function (Activity $activity): void {
                if ($activity->properties->has('reason')) {
                    $activity->properties = $activity->properties->except('reason');
                    $activity->save();
                }
            });
    }

    /** @return list<int> */
    private function scrubAliases(Guest $locked): array
    {
        // Scrub display names on merged aliases so personal data does not survive via redirects or DB rows.
        $aliases = Guest::query()
            ->where('property_id', $locked->property_id)
            ->where('merged_into_id', $locked->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $subjectIds = [$locked->id];

        foreach ($aliases as $alias) {
            $aliasPlaceholder = __('Archived User #:id', ['id' => $alias->id]);
            $alias->forceFill([
                'full_name' => $aliasPlaceholder,
                'name_key' => $this->guestName->key($aliasPlaceholder),
            ])->save();
            $subjectIds[] = $alias->id;
        }

        return $subjectIds;
    }

    private function removeDocuments(Guest $locked): int
    {
        $documents = $locked->documents()->with('media')->get();

        foreach ($documents as $document) {
            $this->scanStorage->retire($document->media);

            GuestIdentityDocument::withoutEvents(static function () use ($document): void {
                $document->delete();
            });
        }

        return $documents->count();
    }
}
