<?php

declare(strict_types=1);

namespace App\Actions\Guests;

use App\Data\Guests\IdentityDocumentInputData;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Guests\IdentityNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final class UpdateIdentityDocument
{
    public function __construct(
        private IdentityNumber $identityNumber,
        private IdentityScanStorage $scanStorage,
    ) {}

    /**
     * Save the document's fields and scans. Old scan files are removed only after commit.
     * Returns false when the guest is merged or anonymized.
     *
     * @param  list<string>  $removeScans
     */
    public function __invoke(
        ?User $actor,
        GuestIdentityDocument $document,
        IdentityDocumentInputData $data,
        ?UploadedFile $frontScan = null,
        ?UploadedFile $backScan = null,
        array $removeScans = [],
    ): bool {
        /** @var list<Media> $createdMedia */
        $createdMedia = [];

        try {
            return DB::transaction(function () use ($actor, $document, $data, $frontScan, $backScan, $removeScans, &$createdMedia): bool {
                $lockedGuest = Guest::query()->lockForUpdate()->findOrFail($document->guest_id);

                if ($lockedGuest->merged_into_id !== null || $lockedGuest->anonymized_at !== null) {
                    return false;
                }

                $lockedDoc = GuestIdentityDocument::query()->lockForUpdate()->findOrFail($document->id);
                $normalized = $this->identityNumber->normalize($data->number);

                $lockedDoc->fill([
                    'type' => $data->type,
                    'number' => $normalized,
                    'issuing_country_code' => $data->issuingCountryCode ?? $data->type->defaultIssuingCountry(),
                    'expires_on' => $data->expiresOn,
                ]);
                $lockedDoc->number_hmac = $this->identityNumber->hmac($lockedGuest->property_id, $normalized);

                $changed = array_values(array_diff(array_keys($lockedDoc->getDirty()), ['number_hmac']));
                $lockedDoc->save();

                $filesToDeleteAfterCommit = [];

                foreach ([GuestIdentityDocument::FRONT_SCAN => $frontScan, GuestIdentityDocument::BACK_SCAN => $backScan] as $collection => $file) {
                    $existing = $lockedDoc->getMedia($collection);

                    if ($file !== null) {
                        $createdMedia[] = $this->scanStorage->store($lockedDoc, $file, $collection);
                        $filesToDeleteAfterCommit = [...$filesToDeleteAfterCommit, ...$this->scanStorage->detachForDeferredDeletion($existing)];
                        $changed[] = $collection;
                    } elseif (in_array($collection, $removeScans, true) && $existing->isNotEmpty()) {
                        $filesToDeleteAfterCommit = [...$filesToDeleteAfterCommit, ...$this->scanStorage->detachForDeferredDeletion($existing)];
                        $changed[] = $collection;
                    }
                }

                activity()
                    ->performedOn($lockedGuest)
                    ->causedBy($actor)
                    ->event('guest.document_updated')
                    ->withProperties([
                        'property_id' => $lockedGuest->property_id,
                        'document_id' => $lockedDoc->id,
                        'changed' => array_values(array_unique($changed)),
                    ])
                    ->tap(static function (Activity $activity) use ($lockedGuest): void {
                        $activity->property_id = $lockedGuest->property_id;
                    })
                    ->log('Guest ID document updated');

                $this->scanStorage->deleteFilesAfterCommit($filesToDeleteAfterCommit);

                return true;
            });
        } catch (Throwable $exception) {
            $this->scanStorage->cleanupOnRollback($createdMedia);

            throw $exception;
        }
    }
}
