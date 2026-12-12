<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RemoveIdentityDocument
{
    public function __construct(
        private IdentityScanStorage $scanStorage,
    ) {}

    /**
     * Delete the document, its lookup HMAC and its scan files (after commit).
     * Returns false when the guest is merged or anonymized.
     */
    public function __invoke(User $actor, GuestIdentityDocument $document): bool
    {
        return DB::transaction(function () use ($actor, $document): bool {
            $lockedGuest = Guest::query()->lockForUpdate()->findOrFail($document->guest_id);

            if ($lockedGuest->merged_into_id !== null || $lockedGuest->anonymized_at !== null) {
                return false;
            }

            $lockedDoc = GuestIdentityDocument::query()->lockForUpdate()->findOrFail($document->id);
            $type = $lockedDoc->type->value;
            $documentId = $lockedDoc->id;

            $filesToDeleteAfterCommit = $this->scanStorage->detachForDeferredDeletion($lockedDoc->media()->get());

            GuestIdentityDocument::withoutEvents(static function () use ($lockedDoc): void {
                $lockedDoc->delete();
            });

            activity()
                ->performedOn($lockedGuest)
                ->causedBy($actor)
                ->event('guest.document_removed')
                ->withProperties([
                    'property_id' => $lockedGuest->property_id,
                    'document_id' => $documentId,
                    'type' => $type,
                ])
                ->tap(static function (Activity $activity) use ($lockedGuest): void {
                    $activity->property_id = $lockedGuest->property_id;
                })
                ->log('Guest ID document removed');

            $this->scanStorage->deleteFilesAfterCommit($filesToDeleteAfterCommit);

            return true;
        });
    }
}
