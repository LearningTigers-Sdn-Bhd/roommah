<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Registration\RegistrationCard;
use App\Services\Registration\RegistrationCardPdf;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class StoreRegistrationCardPdf
{
    public function __construct(
        private RegistrationCardPdf $pdf,
    ) {}

    public function __invoke(RegistrationCard $card): ?Media
    {
        if ($card->status !== RegistrationCardStatus::Signed) {
            return null;
        }

        $existing = $card->getFirstMedia(RegistrationCard::PDF);

        if ($existing instanceof Media) {
            $this->pdf->verifiedSignatureDataUri($card);

            return $existing;
        }

        $bytes = $this->pdf->renderSigned($card);
        $filename = Str::slug((string) ($card->number ?? "card-{$card->id}")).'.pdf';

        return $card
            ->addMediaFromString($bytes)
            ->usingFileName($filename)
            ->toMediaCollection(RegistrationCard::PDF);
    }
}
