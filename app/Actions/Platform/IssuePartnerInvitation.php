<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Partner;
use App\Models\User;
use App\Notifications\Platform\PartnerInvitationNotice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class IssuePartnerInvitation
{
    public function __invoke(User $admin, string $name, string $email): Partner
    {
        $email = Str::lower(trim($email));

        try {
            return DB::transaction(function () use ($admin, $name, $email): Partner {
                if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    throw ActionRefused::because(__('That email already has an account. Use a new email address.'), 'partner_email_taken');
                }

                $partner = Partner::query()->create(['name' => trim($name), 'status' => PartnerStatus::Invited]);
                $this->rotate($admin, $partner, $email);

                return $partner;
            });
        } catch (UniqueConstraintViolationException) {
            throw ActionRefused::because(__('This email already has an open partner invitation.'), 'partner_email_invited');
        }
    }

    public function resend(User $admin, Partner $partner): void
    {
        DB::transaction(function () use ($admin, $partner): void {
            $locked = Partner::query()->lockForUpdate()->findOrFail($partner->id);
            $invitation = $locked->invitation()->lockForUpdate()->first();
            if ($locked->status !== PartnerStatus::Invited || $invitation === null || $invitation->closed_at !== null) {
                throw ActionRefused::because(__('Only an open invitation can be resent.'), 'partner_invitation_closed');
            }

            $this->rotate($admin, $locked, $invitation->email);
        });
    }

    private function rotate(User $admin, Partner $partner, string $email): void
    {
        $token = Str::random(48);
        $partner->invitation()->updateOrCreate([], [
            'email' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(72), 'invited_by' => $admin->id,
        ]);
        Notification::route('mail', $email)->notify(new PartnerInvitationNotice($partner->name, $token));

        activity()->causedBy($admin)->event('partner.invitation-issued')
            ->withProperties(['partner_id' => $partner->id])->log('Partner invitation issued');
    }
}
