<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\UpdateGuest;
use App\Actions\Guests\UpdateIdentityDocument;
use App\Actions\Registration\PrepareRegistrationCard;
use App\Actions\Registration\SignRegistrationCard;
use App\Data\Guests\IdentityDocumentInputData;
use App\Data\Registration\SignRegistrationCardData;
use App\Enums\Property\Locale;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\ReservationUnit;
use App\Services\SelfCheckIn\StayAccess;
use App\Services\SelfCheckIn\StayRegistration;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SensitiveParameter;

final class UpdateStayRegistration
{
    private const array PROFILE_FIELDS = [
        'full_name' => ['full_name'],
        'nationality' => ['nationality_code'],
        'date_of_birth' => ['date_of_birth'],
        'gender' => ['gender'],
        'phone' => ['phone'],
        'address' => ['address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country_code'],
    ];

    public function __construct(
        private readonly StayAccess $access,
        private readonly StayRegistration $registration,
        private readonly PrepareRegistrationCard $prepare,
        private readonly UpdateGuest $updateGuest,
        private readonly AddIdentityDocument $addDocument,
        private readonly UpdateIdentityDocument $updateDocument,
        private readonly SignRegistrationCard $signCard,
    ) {}

    /** @param array<string, string|null> $details */
    public function details(Property $property, int $grantId, #[SensitiveParameter] array $details): ReservationUnit
    {
        return $this->change($property, $grantId, function (ReservationUnit $stay, RegistrationCard $card, Guest $guest) use ($details): void {
            $fields = $this->registration->fields($stay);
            $profile = [];

            foreach (self::PROFILE_FIELDS as $field => $keys) {
                if ($fields[$field] !== FieldVisibility::Hidden) {
                    $profile += Arr::only($details, $keys);
                }
            }

            if ($profile !== []) {
                ($this->updateGuest)(null, $guest, $profile, tagNames: null);
            }

            foreach ([RegistrationCardField::VehiclePlate, RegistrationCardField::Remarks] as $field) {
                if ($fields[$field->value] !== FieldVisibility::Hidden && array_key_exists($field->value, $details)) {
                    $card->setAttribute($field->value, $details[$field->value]);
                }
            }

            if ($card->isDirty()) {
                $card->save();
            }
        });
    }

    public function identity(
        Property $property,
        int $grantId,
        #[SensitiveParameter] IdentityDocumentInputData $input,
        #[SensitiveParameter] ?UploadedFile $front,
        #[SensitiveParameter] ?UploadedFile $back,
    ): ReservationUnit {
        return $this->change($property, $grantId, function (ReservationUnit $stay, RegistrationCard $card, Guest $guest) use ($input, $front, $back): void {
            $visibility = $this->registration->fields($stay)[RegistrationCardField::IdentityDocument->value];
            if ($visibility === FieldVisibility::Hidden) {
                throw ActionRefused::because(__('This stay does not collect identity documents online.'), 'identity_unavailable');
            }

            $document = $guest->documents()->where('type', $input->type)->forNumber($stay->property_id, $input->number)
                ->latest('id')->lockForUpdate()->first();

            if ($document === null) {
                $document = ($this->addDocument)(null, $guest, $input, $front, $back);
            } else {
                $front = $this->changedScan($document, $front, GuestIdentityDocument::FRONT_SCAN);
                $back = $this->changedScan($document, $back, GuestIdentityDocument::BACK_SCAN);
                if ($front !== null || $back !== null || $document->issuing_country_code !== ($input->issuingCountryCode ?? $input->type->defaultIssuingCountry())
                    || $document->expires_on?->toDateString() !== $input->expiresOn) {
                    ($this->updateDocument)(null, $document, $input, $front, $back);
                }
                $document->refresh();
            }

            if ($document === null) {
                throw $this->staffHelp();
            }

            if ($visibility === FieldVisibility::Required && ! $this->registration->hasPhotos($document)) {
                throw $this->identityPhotoRequired();
            }

            $card->forceFill(['identity_document_id' => $document->id])->save();
        });
    }

    /** @param list<int> $ticks */
    public function sign(
        Property $property,
        int $grantId,
        Locale $locale,
        int $expectedTermsId,
        array $ticks,
        #[SensitiveParameter] string $signature,
        #[SensitiveParameter] string $signerName,
        bool $marketingConsent,
    ): ReservationUnit {
        return $this->change($property, $grantId, function (ReservationUnit $stay, RegistrationCard $card, Guest $guest) use ($property, $grantId, $locale, $expectedTermsId, $ticks, $signature, $signerName, $marketingConsent): void {
            if ($card->status === RegistrationCardStatus::Signed) {
                return;
            }

            $fields = $this->registration->fields($stay);
            $document = $this->registration->document($card, $guest, forUpdate: true);
            if ($fields[RegistrationCardField::IdentityDocument->value] === FieldVisibility::Required && ! $this->registration->hasPhotos($document)) {
                throw $this->identityPhotoRequired();
            }

            $this->requireDetails($guest, $card, $fields);

            ($this->signCard)(null, $card, new SignRegistrationCardData(
                profile: [],
                identity: null,
                identityDocumentId: $document?->id,
                vehiclePlate: $card->vehicle_plate,
                remarks: $card->remarks,
                marketingConsent: $marketingConsent && $fields[RegistrationCardField::MarketingConsent->value] !== FieldVisibility::Hidden,
                locale: $locale,
                ticks: $ticks,
                signature: $signature,
                signerName: $signerName,
                expectedTermsId: $expectedTermsId,
            ), authorizeStay: function (RegistrationCard $locked) use ($property, $grantId, $stay, $card): void {
                $authorized = $this->access->resolve($property, $grantId, forUpdate: true);

                if ($authorized?->id !== $stay->id || $locked->unit_guest_id !== $card->unit_guest_id) {
                    throw $this->unavailable();
                }
            });
        }, allowSigned: true);
    }

    /** @param Closure(ReservationUnit, RegistrationCard, Guest): void $apply */
    private function change(Property $property, int $grantId, Closure $apply, bool $allowSigned = false): ReservationUnit
    {
        return DB::transaction(function () use ($property, $grantId, $apply, $allowSigned): ReservationUnit {
            $stay = $this->access->resolve($property, $grantId, forUpdate: true) ?? throw $this->unavailable();
            $primary = $this->registration->primary($stay) ?? throw $this->staffHelp();
            $card = $this->registration->card($stay, $primary, forUpdate: true);

            if ($card === null) {
                // Do not acquire the guest lock before a card lock; staff signing takes card then guest.
                if ($this->registration->activeGuest($stay, $primary) === null || ($card = ($this->prepare)($primary)) === null) {
                    throw $this->staffHelp();
                }
                $card = $this->registration->card($stay, $primary, forUpdate: true) ?? throw $this->staffHelp();
            }

            $guest = $this->registration->activeGuest($stay, $primary, forUpdate: true) ?? throw $this->staffHelp();
            $currentPrimary = $this->registration->primary($stay, forUpdate: true);
            if ($currentPrimary?->id !== $primary->id || $currentPrimary->guest_id !== $guest->id) {
                throw $this->staffHelp();
            }

            if (! $allowSigned && $card->status === RegistrationCardStatus::Signed) {
                throw ActionRefused::because(__('This registration card is already signed. Ask the front desk to make changes.'), 'registration_signed');
            }

            $apply($stay, $card, $guest);

            return $stay;
        });
    }

    /** @param array<string, FieldVisibility> $fields */
    private function requireDetails(Guest $guest, RegistrationCard $card, array $fields): void
    {
        foreach (self::PROFILE_FIELDS as $field => [$key]) {
            if ($fields[$field] === FieldVisibility::Required && blank($guest->getAttribute($key))) {
                throw ActionRefused::because(__('Complete the required guest details before signing.'), 'registration_details_required');
            }
        }

        if ($fields[RegistrationCardField::Email->value] === FieldVisibility::Required && blank($guest->email)) {
            throw $this->staffHelp();
        }

        foreach ([RegistrationCardField::VehiclePlate, RegistrationCardField::Remarks] as $field) {
            if ($fields[$field->value] === FieldVisibility::Required && blank($card->getAttribute($field->value))) {
                throw ActionRefused::because(__('Complete the required stay details before signing.'), 'registration_details_required');
            }
        }
    }

    private function changedScan(GuestIdentityDocument $document, #[SensitiveParameter] ?UploadedFile $upload, string $collection): ?UploadedFile
    {
        if ($upload === null) {
            return null;
        }

        $media = $document->getFirstMedia($collection);
        if ($media === null) {
            return $upload;
        }

        $path = $media->getPathRelativeToRoot();
        $disk = Storage::disk($media->disk);
        $checksum = $disk->exists($path) ? $disk->checksum($path, ['checksum_algo' => 'sha256']) : false;

        return is_string($checksum) && $checksum === hash_file('sha256', $upload->getPathname()) ? null : $upload;
    }

    private function identityPhotoRequired(): ActionRefused
    {
        return ActionRefused::because(__('Upload the required photos of the identity document for this stay.'), 'identity_photo_required');
    }

    private function staffHelp(): ActionRefused
    {
        return ActionRefused::because(__('This registration needs help from the front desk.'), 'registration_staff_help');
    }

    private function unavailable(): ActionRefused
    {
        return ActionRefused::because(__('Stay access unavailable.'), 'stay_access_unavailable', 404);
    }
}
