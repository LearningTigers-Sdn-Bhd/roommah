<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use App\Notifications\Owners\UnitOwnerInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class ResendUnitOwnerInvitation
{
    private const int MINUTES_BETWEEN_SENDS = 5;

    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sends a pending invitation again with a fresh token, so the earlier link stops working.
     */
    public function __invoke(User $actor, UnitOwner $unitOwner): void
    {
        DB::transaction(function () use ($actor, $unitOwner): void {
            $owner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);
            $link = $owner->links()->where('status', UnitOwnerLinkStatus::Pending->value)->lockForUpdate()->first();

            if (! $link instanceof UnitOwnerUser) {
                throw ActionRefused::because(__('There is no pending invitation to send again.'), 'invitation_not_pending');
            }

            if ($link->last_sent_at?->greaterThan(now()->subMinutes(self::MINUTES_BETWEEN_SENDS))) {
                throw ActionRefused::because(__('This invitation was sent a moment ago. Wait a few minutes before sending it again.'), 'invitation_recent');
            }

            $token = $link->user_id === null ? Str::random(48) : null;
            $link->forceFill([
                'token_hash' => $token === null ? null : hash('sha256', $token),
                'expires_at' => $token === null ? null : now()->addHours(UnitOwnerUser::VALID_HOURS),
                'last_sent_at' => now(),
            ])->save();

            ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.login-resent', 'Unit owner invitation sent again', ['link_id' => $link->id]);

            Notification::route('mail', $link->email)->notify(new UnitOwnerInvitationNotification($link->load('property'), $token));
        });
    }
}
