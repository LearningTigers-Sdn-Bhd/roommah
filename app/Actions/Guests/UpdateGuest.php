<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Guests\GuestName;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class UpdateGuest
{
    public function __construct(
        private SyncGuestTags $syncGuestTags,
        private GuestName $guestName,
        private AddIdentityDocument $addIdentityDocument,
        private UpdateIdentityDocument $updateIdentityDocument,
    ) {}

    /**
     * Save the guest's profile fields and tags. Returns false when the guest was merged into another guest
     * or anonymized, because those profiles are closed.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>|null  $tagNames  Null leaves existing tags untouched.
     */
    public function __invoke(
        ?User $actor,
        Guest $guest,
        array $attributes,
        ?array $tagNames = [],
        ?IdentityDocumentInputData $identity = null,
        ?UploadedFile $identityPhoto = null,
        ?int $identityDocumentId = null,
    ): bool {
        return DB::transaction(function () use ($actor, $guest, $attributes, $tagNames, $identity, $identityPhoto, $identityDocumentId): bool {
            $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

            if ($locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                return false;
            }

            $locked->fill($attributes);
            $changed = array_keys($locked->getDirty());
            $locked->name_key = $this->guestName->key($locked->full_name);
            $locked->save();

            if ($tagNames !== null) {
                ($this->syncGuestTags)($locked, $tagNames);
            }

            if ($identity !== null) {
                $this->saveDocument($actor, $locked, $identity, $identityPhoto, $identityDocumentId);
            }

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

    private function saveDocument(?User $actor, Guest $locked, IdentityDocumentInputData $identity, ?UploadedFile $identityPhoto, ?int $identityDocumentId): void
    {
        $document = $identityDocumentId !== null
            ? $locked->documents()->where('property_id', $locked->property_id)->findOrFail($identityDocumentId)
            : $locked->documents()->where('type', $identity->type)->oldest('id')->first();

        if ($document === null) {
            ($this->addIdentityDocument)($actor, $locked, $identity, $identityPhoto);
        } else {
            $updatedInput = new IdentityDocumentInputData(
                type: $identity->type,
                number: $identity->number,
                issuingCountryCode: $identity->issuingCountryCode,
                expiresOn: $document->expires_on?->toDateString(),
            );
            ($this->updateIdentityDocument)($actor, $document, $updatedInput, $identityPhoto);
        }
    }
}
