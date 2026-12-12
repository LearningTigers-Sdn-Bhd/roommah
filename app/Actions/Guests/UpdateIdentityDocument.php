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
        return DB::transaction(function () use ($actor, $document, $data, $frontScan, $backScan, $removeScans): bool {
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

            foreach ([GuestIdentityDocument::FRONT_SCAN => $frontScan, GuestIdentityDocument::BACK_SCAN => $backScan] as $collection => $file) {
                $existing = $lockedDoc->getMedia($collection);

                if ($file !== null) {
                    $this->scanStorage->store($lockedDoc, $file, $collection);
                    $this->scanStorage->retire($existing);
                    $changed[] = $collection;
                } elseif (in_array($collection, $removeScans, true) && $existing->isNotEmpty()) {
                    $this->scanStorage->retire($existing);
                    $changed[] = $collection;
                }
            }

            $this->logChange($actor, $lockedGuest, $lockedDoc, $changed);

            return true;
        });
    }

    /** @param list<string> $changed */
    private function logChange(?User $actor, Guest $lockedGuest, GuestIdentityDocument $lockedDoc, array $changed): void
    {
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
    }
}
