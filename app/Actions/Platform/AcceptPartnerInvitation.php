<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Partner;
use App\Models\Platform\PartnerInvitation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class AcceptPartnerInvitation
{
    public function __invoke(string $token, string $name, string $password): User
    {
        $hash = hash('sha256', $token);

        try {
            return DB::transaction(function () use ($hash, $name, $password): User {
                $partnerId = PartnerInvitation::query()->where('token_hash', $hash)->value('partner_id');
                $partner = $partnerId !== null ? Partner::query()->lockForUpdate()->find((int) $partnerId) : null;
                $invitation = $partner?->invitation()->where('token_hash', $hash)->lockForUpdate()->first();

                if ($partner?->status !== PartnerStatus::Invited || $invitation === null
                    || $invitation->closed_at !== null || $invitation->expires_at->lte(now())
                    || User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
                    throw $this->unavailable();
                }

                $user = new User(['name' => trim($name), 'email' => $invitation->email, 'password' => $password]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $partner->update(['status' => PartnerStatus::Active, 'user_id' => $user->id]);
                $invitation->update(['closed_at' => now()]);

                activity()->causedBy($user)->event('partner.invitation-accepted')
                    ->withProperties(['partner_id' => $partner->id])->log('Partner accepted invitation');

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->unavailable();
        }
    }

    private function unavailable(): ActionRefused
    {
        return ActionRefused::because(__('This invitation is unavailable. Ask Roommah support for a new link.'), 'partner_invitation_unavailable');
    }
}
