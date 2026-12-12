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

final class AddIdentityDocument
{
    public function __construct(
        private IdentityNumber $identityNumber,
        private IdentityScanStorage $scanStorage,
    ) {}

    /**
     * Add an ID document with optional scans. Returns null when the guest is merged or anonymized.
     */
    public function __invoke(
        ?User $actor,
        Guest $guest,
        IdentityDocumentInputData $data,
        ?UploadedFile $frontScan = null,
        ?UploadedFile $backScan = null,
    ): ?GuestIdentityDocument {
        /** @var list<Media> $createdMedia */
        $createdMedia = [];

        try {
            return DB::transaction(function () use ($actor, $guest, $data, $frontScan, $backScan, &$createdMedia): ?GuestIdentityDocument {
                $locked = Guest::query()->lockForUpdate()->findOrFail($guest->id);

                if ($locked->merged_into_id !== null || $locked->anonymized_at !== null) {
                    return null;
                }

                $normalized = $this->identityNumber->normalize($data->number);

                $document = new GuestIdentityDocument([
                    'type' => $data->type,
                    'number' => $normalized,
                    'issuing_country_code' => $data->issuingCountryCode ?? $data->type->defaultIssuingCountry(),
                    'expires_on' => $data->expiresOn,
                ]);
                $document->property_id = $locked->property_id;
                $document->guest_id = $locked->id;
                $document->number_hmac = $this->identityNumber->hmac($locked->property_id, $normalized);
                $document->save();

                if ($frontScan !== null) {
                    $createdMedia[] = $this->scanStorage->store($document, $frontScan, GuestIdentityDocument::FRONT_SCAN);
                }

                if ($backScan !== null) {
                    $createdMedia[] = $this->scanStorage->store($document, $backScan, GuestIdentityDocument::BACK_SCAN);
                }

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('guest.document_added')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'document_id' => $document->id,
                        'type' => $document->type->value,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Guest ID document added');

                return $document;
            });
        } catch (Throwable $exception) {
            $this->scanStorage->cleanupOnRollback($createdMedia);

            throw $exception;
        }
    }
}
