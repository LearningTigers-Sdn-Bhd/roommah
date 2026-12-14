<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\UpdateGuest;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\BusinessDates\DocumentType;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Platform\Activity;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Registration\PropertyRegistrationCardRequirement;
use App\Services\Registration\RegistrationCardSnapshot;
use App\Services\Registration\RegistrationTermsResolver;
use App\Services\Registration\SignatureValidator;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SensitiveParameter;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final class SignRegistrationCard
{
    public function __construct(
        private PropertyRegistrationCardRequirement $requirement,
        private SignatureValidator $signatureValidator,
        private UpdateGuest $updateGuest,
        private AddIdentityDocument $addIdentityDocument,
        private RegistrationTermsResolver $termsResolver,
        private RegistrationCardSnapshot $snapshot,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    /**
     * Validate signature, update guest details, freeze snapshot, store private signature,
     * invalidate any active signing link, and mark the card Signed.
     *
     * @param  (Closure(RegistrationCard): void)|null  $authorizeStay  Revalidate stay access under transaction, or throw.
     */
    public function __invoke(
        ?User $actor,
        RegistrationCard $card,
        #[SensitiveParameter] SignRegistrationCardData $data,
        ?Closure $authorizeStay = null,
    ): RegistrationCard {
        $signature = $this->signatureValidator->validate($data->signature);

        if ($signature === null) {
            throw ActionRefused::because(
                __('The signature image is invalid or exceeds the allowed size and dimensions.'),
                'invalid_signature',
            );
        }

        $storedMedia = null;

        try {
            return DB::transaction(function () use ($actor, $card, $data, $signature, $authorizeStay, &$storedMedia): RegistrationCard {
                $locked = RegistrationCard::query()
                    ->where('property_id', $card->property_id)
                    ->lockForUpdate()
                    ->with(['unitGuest.reservationUnit.roomType', 'property.settings'])
                    ->findOrFail($card->id);

                // A public link may have expired or been replaced while waiting for this lock.
                if ($authorizeStay !== null) {
                    $authorizeStay($locked);
                } elseif ($actor === null && ($locked->signing_token_hash === null
                    || ! hash_equals($locked->signing_token_hash, (string) $card->signing_token_hash)
                    || ! $locked->signing_token_expires_at?->isFuture())) {
                    throw ActionRefused::because(__('This link is no longer valid. Ask the desk for a new link.'), 'invalid_signing_link', 404);
                }

                if (! $locked->status->canTransitionTo(RegistrationCardStatus::Signed)) {
                    throw ActionRefused::because(
                        __('This registration card is no longer a draft and cannot be signed.'),
                        'card_not_draft',
                    );
                }

                if (! $this->requirement->canHaveCard($locked->unitGuest)) {
                    throw ActionRefused::because(
                        __('This stay or guest is not eligible for a registration card.'),
                        'card_ineligible',
                    );
                }

                $property = $locked->property;
                $guest = Guest::query()
                    ->where('property_id', $property->id)
                    ->lockForUpdate()
                    ->findOrFail($locked->unitGuest->guest_id);

                $resolved = $this->termsResolver->resolve(
                    $property,
                    $locked->unitGuest->reservationUnit->roomType,
                    $guest,
                    $data->locale,
                );

                if ($authorizeStay !== null && $resolved !== null) {
                    // Publishing locks the terms document. Re-resolve after taking that lock.
                    TermsDocument::query()->where('property_id', $property->id)->whereKey($resolved->document->id)->lockForUpdate()->first();
                    $resolved = $this->termsResolver->resolve(
                        $property,
                        $locked->unitGuest->reservationUnit->roomType,
                        $guest,
                        $data->locale,
                    );
                }

                if ($resolved === null || $resolved->locale !== $data->locale) {
                    throw ActionRefused::because(
                        __('Published registration terms are not available for the selected language.'),
                        'terms_unavailable',
                    );
                }

                if ($data->expectedTermsId !== null && $resolved->terms->id !== $data->expectedTermsId) {
                    throw ActionRefused::because(
                        __('The registration terms have changed. Reload the card to review the latest terms before signing.'),
                        'stale_terms_version',
                    );
                }

                if (! $this->snapshot->ticksCover($resolved->terms->body, $data->ticks)) {
                    throw ActionRefused::because(
                        __('Please tick every required confirmation item before signing.'),
                        'incomplete_checklist',
                    );
                }

                $updated = ($this->updateGuest)($actor, $guest, [
                    ...$data->profile,
                    'preferred_locale' => $data->locale,
                ], tagNames: $authorizeStay === null ? [] : null);

                if (! $updated) {
                    throw ActionRefused::because(
                        __('The guest profile is closed and cannot be updated.'),
                        'guest_closed',
                    );
                }

                if ($data->marketingConsent && $guest->marketing_consent_at === null) {
                    $guest->forceFill(['marketing_consent_at' => now()])->save();
                }

                $document = $this->resolveIdentityDocument($actor, $guest, $data);
                $signedAt = now();
                $guest->refresh();
                $locked->vehicle_plate = $data->vehiclePlate;
                $locked->remarks = $data->remarks;

                $locked->forceFill([
                    'status' => RegistrationCardStatus::Signed,
                    'number' => ($this->nextDocumentNumber)($property, DocumentType::RegistrationCard)->reference,
                    'identity_document_id' => $document?->id,
                    'terms_id' => $resolved->terms->id,
                    'signed_at' => $signedAt,
                    'signer_name' => $data->signerName,
                    'signature_sha256' => $signature->sha256,
                    'signing_token_hash' => null,
                    'signing_token_expires_at' => null,
                    'snapshot' => $this->snapshot->build(
                        $property,
                        $locked,
                        $guest,
                        $document,
                        $resolved->terms,
                        null,
                        $data->ticks,
                        $data->signerName,
                        $signedAt,
                        $signature->sha256,
                    ),
                ])->save();

                $storedMedia = $locked
                    ->addMediaFromString($signature->bytes)
                    ->usingFileName('signature.png')
                    ->toMediaCollection(RegistrationCard::SIGNATURE);

                if ($authorizeStay !== null) {
                    $disk = $storedMedia->disk;
                    $path = $storedMedia->getPathRelativeToRoot();
                    DB::afterRollBack(static fn () => Storage::disk($disk)->delete($path));
                }

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('registration_card.signed')
                    ->withProperties([
                        'number' => $locked->number,
                        'terms_id' => $resolved->terms->id,
                        'locale' => $data->locale->value,
                    ])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Registration card signed');

                return $locked->refresh();
            });
        } catch (Throwable $exception) {
            if ($authorizeStay === null && $storedMedia instanceof Media) {
                $storedMedia->delete();
            }

            throw $exception;
        }
    }

    private function resolveIdentityDocument(?User $actor, Guest $guest, #[SensitiveParameter] SignRegistrationCardData $data): ?GuestIdentityDocument
    {
        if ($data->identity !== null) {
            return ($this->addIdentityDocument)($actor, $guest, $data->identity);
        }

        if ($data->identityDocumentId !== null) {
            return GuestIdentityDocument::query()
                ->where('property_id', $guest->property_id)
                ->where('guest_id', $guest->id)
                ->find($data->identityDocumentId);
        }

        return null;
    }
}
