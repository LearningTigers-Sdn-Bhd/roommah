<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Platform\Activity;
use App\Models\Registration\RegistrationCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class VoidRegistrationCard
{
    public function __invoke(User $actor, RegistrationCard $card, string $reason): bool
    {
        return DB::transaction(function () use ($actor, $card, $reason): bool {
            $locked = RegistrationCard::query()
                ->where('property_id', $card->property_id)
                ->lockForUpdate()
                ->findOrFail($card->id);

            if (! $locked->status->canTransitionTo(RegistrationCardStatus::Void)) {
                return false;
            }

            $wasSigned = $locked->status === RegistrationCardStatus::Signed;

            $locked->forceFill([
                'status' => RegistrationCardStatus::Void,
                'void_reason' => trim($reason),
                'voided_at' => now(),
                'signing_token_hash' => null,
                'signing_token_expires_at' => null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('registration_card.voided')
                ->withProperties([
                    'was_signed' => $wasSigned,
                    'reason' => $locked->void_reason,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Registration card voided');

            return true;
        });
    }
}
