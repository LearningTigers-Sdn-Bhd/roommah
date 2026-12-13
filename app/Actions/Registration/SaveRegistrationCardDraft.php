<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Actions\Guests\AddIdentityDocument;
use App\Data\Registration\RegistrationCardDraftData;
use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Registration\RegistrationCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveRegistrationCardDraft
{
    public function __construct(
        private AddIdentityDocument $addIdentityDocument,
    ) {}

    public function __invoke(User $actor, RegistrationCard $card, RegistrationCardDraftData $data): bool
    {
        return DB::transaction(function () use ($actor, $card, $data): bool {
            $locked = RegistrationCard::query()
                ->where('property_id', $card->property_id)
                ->lockForUpdate()
                ->with('unitGuest')
                ->findOrFail($card->id);

            if ($locked->status !== RegistrationCardStatus::Draft) {
                return false;
            }

            $documentId = $data->identityDocumentId;

            if ($data->identity !== null) {
                $guest = Guest::query()
                    ->where('property_id', $locked->property_id)
                    ->findOrFail($locked->unitGuest->guest_id);

                $document = ($this->addIdentityDocument)($actor, $guest, $data->identity);

                if ($document === null) {
                    return false;
                }

                $documentId = $document->id;
            } elseif ($documentId !== null) {
                $belongs = GuestIdentityDocument::query()
                    ->where('property_id', $locked->property_id)
                    ->where('guest_id', $locked->unitGuest->guest_id)
                    ->whereKey($documentId)
                    ->exists();

                if (! $belongs) {
                    return false;
                }
            }

            $locked->forceFill([
                'identity_document_id' => $documentId,
                'vehicle_plate' => $data->vehiclePlate,
                'remarks' => $data->remarks,
            ])->save();

            return true;
        });
    }
}
