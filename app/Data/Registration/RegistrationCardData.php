<?php

declare(strict_types=1);

namespace App\Data\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Registration\RegistrationCard;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RegistrationCardData extends Data
{
    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    public function __construct(
        public int $id,
        public int $unitGuestId,
        public ?string $number,
        public RegistrationCardStatus $status,
        public ?int $identityDocumentId,
        public ?int $termsId,
        public ?string $vehiclePlate,
        public ?string $remarks,
        public ?string $signerName,
        public ?string $signedAt,
        public ?string $voidReason,
        public ?string $voidedAt,
        public bool $hasActiveLink,
        public ?string $linkExpiresAt,
        public ?array $snapshot,
    ) {}

    public static function fromModel(RegistrationCard $card): self
    {
        $hasActiveLink = $card->status === RegistrationCardStatus::Draft
            && $card->signing_token_hash !== null
            && $card->signing_token_expires_at !== null
            && $card->signing_token_expires_at->isFuture();

        return new self(
            id: $card->id,
            unitGuestId: $card->unit_guest_id,
            number: $card->number,
            status: $card->status,
            identityDocumentId: $card->identity_document_id,
            termsId: $card->terms_id,
            vehiclePlate: $card->vehicle_plate,
            remarks: $card->remarks,
            signerName: $card->signer_name,
            signedAt: $card->signed_at?->toIso8601String(),
            voidReason: $card->void_reason,
            voidedAt: $card->voided_at?->toIso8601String(),
            hasActiveLink: $hasActiveLink,
            linkExpiresAt: $hasActiveLink ? $card->signing_token_expires_at->toIso8601String() : null,
            snapshot: $card->snapshot,
        );
    }
}
