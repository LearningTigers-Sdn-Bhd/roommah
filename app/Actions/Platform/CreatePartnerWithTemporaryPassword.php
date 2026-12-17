<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Data\Platform\PartnerSignInData;
use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Partner;
use App\Models\Platform\PartnerInvitation;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CreatePartnerWithTemporaryPassword
{
    /** An Active partner whose login must set its own password at first sign-in. */
    public function __invoke(User $admin, string $partnerName, string $name, string $email): PartnerSignInData
    {
        $email = Str::lower(trim($email));

        try {
            return DB::transaction(function () use ($admin, $partnerName, $name, $email): PartnerSignInData {
                if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()
                    || PartnerInvitation::query()->where('email', $email)->whereNull('closed_at')->exists()) {
                    throw $this->taken($email);
                }

                $password = Str::password(12, symbols: false);
                $user = new User(['name' => trim($name), 'email' => $email, 'password' => $password]);
                $user->forceFill(['initial_password_expires_at' => now()->addHours(PartnerSignInData::VALID_HOURS)])->save();
                $partner = Partner::query()->create(['name' => trim($partnerName), 'status' => PartnerStatus::Active, 'user_id' => $user->id]);

                activity()->causedBy($admin)->event('partner.created-with-temporary-password')
                    ->withProperties(['partner_id' => $partner->id])->log('Partner created with a temporary password');

                return new PartnerSignInData($partner->id, $email, $password);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->taken($email);
        }
    }

    private function taken(string $email): ActionRefused
    {
        return ActionRefused::because(__(':email already has an account or an open invitation. Use another email address.', ['email' => $email]), 'partner_email_taken');
    }
}
