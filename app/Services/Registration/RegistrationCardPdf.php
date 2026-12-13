<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardHeader;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Models\Reservations\UnitGuest;
use App\Support\SafePdfFactory;
use Illuminate\Support\Facades\Storage;

/**
 * Renders signed (from frozen snapshot) and blank printable registration card PDFs via SafePdfFactory.
 */
final class RegistrationCardPdf
{
    public function __construct(
        private SafePdfFactory $pdfFactory,
        private RegistrationTermsResolver $termsResolver,
        private TermsRenderer $termsRenderer,
        private RegistrationCardStay $stay,
    ) {}

    /**
     * Render a signed card strictly from its frozen snapshot and integrity-verified private signature.
     */
    public function renderSigned(RegistrationCard $card): string
    {
        if ($card->status !== RegistrationCardStatus::Signed || ! is_array($card->snapshot)) {
            throw ActionRefused::because(__('Only a signed registration card can be downloaded as a signed PDF.'), 'card_not_signed');
        }

        $signatureDataUri = $this->verifiedSignatureDataUri($card);

        return $this->pdfFactory->fromView('pdf.registration-card', [
            'isBlank' => false,
            'number' => $card->number,
            'propertyName' => (string) ($card->snapshot['property_name'] ?? $card->property->name),
            'header' => (string) ($card->snapshot['header'] ?? RegistrationCardHeader::Compact->value),
            'fields' => is_array($card->snapshot['fields'] ?? null) ? $card->snapshot['fields'] : [],
            'terms' => is_array($card->snapshot['terms'] ?? null) ? $card->snapshot['terms'] : ['html' => '', 'items' => []],
            'signerName' => (string) ($card->snapshot['signer_name'] ?? $card->signer_name ?? ''),
            'signedAt' => (string) ($card->snapshot['signed_at'] ?? ''),
            'signatureDataUri' => $signatureDataUri,
        ])->output();
    }

    /**
     * Render a blank printable registration form for a unit guest.
     */
    public function renderBlank(Property $property, UnitGuest $unitGuest): string
    {
        $property->loadMissing('settings');
        $unitGuest->loadMissing(['guest', 'reservationUnit.roomType']);

        $resolved = $this->termsResolver->resolve(
            $property,
            $unitGuest->reservationUnit->roomType,
            $unitGuest->guest,
        );

        if ($resolved === null) {
            throw ActionRefused::because(
                __('Publish registration terms before printing a registration card.'),
                'missing_registration_terms',
            );
        }

        $stayValues = $this->stay->valuesFor($unitGuest, $property);
        $visibleFields = RegistrationCardFieldSetting::query()
            ->where('property_id', $property->id)
            ->ordered()
            ->get()
            ->filter(static fn (RegistrationCardFieldSetting $setting): bool => $setting->visibility !== FieldVisibility::Hidden)
            ->map(static fn (RegistrationCardFieldSetting $setting): array => [
                'field' => $setting->field->value,
                'label' => $setting->field->label(),
                'value' => $setting->field->isDisplayOnly() ? ($stayValues[$setting->field->value] ?? '') : '',
            ])
            ->values()
            ->all();

        $renderedTerms = $this->termsRenderer->render(
            $resolved->terms->body,
            $this->termsRenderer->valuesFor($property),
        );

        return $this->pdfFactory->fromView('pdf.registration-card', [
            'isBlank' => true,
            'number' => null,
            'propertyName' => $property->name,
            'header' => ($property->settings->registration_card_header ?? RegistrationCardHeader::Compact)->value,
            'fields' => $visibleFields,
            'terms' => $renderedTerms,
            'signerName' => '',
            'signedAt' => '',
            'signatureDataUri' => null,
        ])->output();
    }

    private function verifiedSignatureDataUri(RegistrationCard $card): string
    {
        $media = $card->getFirstMedia(RegistrationCard::SIGNATURE);

        if ($media === null || $card->signature_sha256 === null) {
            throw ActionRefused::because(
                __('The stored signature file is missing or cannot be verified.'),
                'signature_integrity_failed',
            );
        }

        $disk = Storage::disk($media->disk);
        $relativePath = $media->getPathRelativeToRoot();

        if (! $disk->exists($relativePath)) {
            throw ActionRefused::because(
                __('The stored signature file is missing or cannot be verified.'),
                'signature_integrity_failed',
            );
        }

        $bytes = $disk->get($relativePath);

        if (! is_string($bytes) || ! hash_equals($card->signature_sha256, hash('sha256', $bytes))) {
            throw ActionRefused::because(
                __('The stored signature failed integrity verification.'),
                'signature_integrity_failed',
            );
        }

        return SignatureValidator::PNG_PREFIX.base64_encode($bytes);
    }
}
