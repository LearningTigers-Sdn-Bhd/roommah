<?php

declare(strict_types=1);

namespace App\Http\Controllers\Registration;

use App\Actions\Registration\StoreRegistrationCardPdf;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\UnitGuest;
use App\Services\Registration\RegistrationCardPdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class RegistrationCardPdfController extends Controller
{
    public function signed(
        Property $property,
        Reservation $reservation,
        RegistrationCard $registrationCard,
        StoreRegistrationCardPdf $storePdf,
        RegistrationCardPdf $pdf,
    ): Response {
        $registrationCard->loadMissing('unitGuest.reservationUnit');
        abort_unless($registrationCard->unitGuest->reservationUnit->reservation_id === $reservation->id, 404);

        try {
            $media = $storePdf($registrationCard);
        } catch (ActionRefused $refused) {
            abort(422, $refused->getMessage());
        }

        if ($media === null) {
            abort(422, __('Only a signed registration card can be downloaded as a signed PDF.'));
        }

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            try {
                $bytes = $pdf->renderSigned($registrationCard);
            } catch (ActionRefused $refused) {
                abort(422, $refused->getMessage());
            }
        } else {
            $bytes = (string) $disk->get($path);
        }

        $filename = Str::slug((string) ($registrationCard->number ?? "card-{$registrationCard->id}")).'.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function blank(
        Property $property,
        Reservation $reservation,
        UnitGuest $unitGuest,
        RegistrationCardPdf $pdf,
    ): Response {
        $unitGuest->loadMissing('reservationUnit');
        abort_unless($unitGuest->reservationUnit->reservation_id === $reservation->id, 404);

        try {
            $bytes = $pdf->renderBlank($property, $unitGuest);
        } catch (ActionRefused $refused) {
            abort(422, $refused->getMessage());
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="registration-card-blank.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
