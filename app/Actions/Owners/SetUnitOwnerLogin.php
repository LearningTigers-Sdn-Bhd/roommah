<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerUser;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Owners\UnitOwnerInvitationNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class SetUnitOwnerLogin
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sets, changes or removes the portal login email of an owner. A new email gets a single-use link to choose a
     * password. An existing owner login gets a pending link it must accept. No password is ever created or sent.
     * Returns false when the login did not change.
     */
    public function __invoke(User $actor, UnitOwner $unitOwner, ?string $email): bool
    {
        $email = $email === null || trim($email) === '' ? null : Str::lower(trim($email));

        try {
            return DB::transaction(fn (): bool => $this->apply($actor, $unitOwner, $email));
        } catch (QueryException $exception) {
            throw ($exception->errorInfo[0] ?? null) === '23505'
                ? ActionRefused::because(__('This email is already the portal login of another unit owner here.'), 'owner_login_taken')
                : $exception;
        }
    }

    private function apply(User $actor, UnitOwner $unitOwner, ?string $email): bool
    {
        $owner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);
        $open = $owner->links()->open()->lockForUpdate()->first();

        if (($open instanceof UnitOwnerUser && $open->email === $email) || ($open === null && $email === null)) {
            return false;
        }

        if ($owner->archived_at !== null) {
            throw ActionRefused::because(__('Restore the unit owner before you change their login.'), 'unit_owner_archived');
        }

        $user = $email === null ? null : $this->loginUser($owner, $email);

        if ($open instanceof UnitOwnerUser) {
            $open->forceFill(['status' => UnitOwnerLinkStatus::Revoked, 'revoked_at' => now(), 'token_hash' => null])->save();
            ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.login-removed', 'Unit owner login removed', ['link_id' => $open->id]);
        }

        if ($email !== null) {
            $this->invite($actor, $owner, $email, $user);
        }

        return true;
    }

    /**
     * The existing login for the email, or null for a new one. Refuses accounts that must not become owner logins.
     */
    private function loginUser(UnitOwner $owner, string $email): ?User
    {
        $openStaffInvitation = StaffInvitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->exists();
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($openStaffInvitation || ($user instanceof User && ! $user->is_unit_owner)) {
            throw ActionRefused::because(__('This email belongs to another kind of account.'), 'owner_login_other_kind');
        }

        if ($user instanceof User && $user->isDeactivated()) {
            throw ActionRefused::because(__('This login is not available.'), 'owner_login_unavailable');
        }

        return $user;
    }

    private function invite(User $actor, UnitOwner $owner, string $email, ?User $user): void
    {
        $token = $user instanceof User ? null : Str::random(48);

        $link = new UnitOwnerUser([
            'unit_owner_id' => $owner->id,
            'user_id' => $user?->id,
            'email' => $email,
            'status' => UnitOwnerLinkStatus::Pending,
            'token_hash' => $token === null ? null : hash('sha256', $token),
            'expires_at' => $token === null ? null : now()->addHours(UnitOwnerUser::VALID_HOURS),
            'invited_by' => $actor->id,
            'last_sent_at' => now(),
        ]);
        $link->property_id = $owner->property_id;
        $link->save();

        ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.login-set', 'Unit owner login invited', [
            'link_id' => $link->id,
            'existing_login' => $user instanceof User,
        ]);

        // The notification waits for the outer commit before it is queued.
        Notification::route('mail', $email)->notify(new UnitOwnerInvitationNotification($link->load('property'), $token));
    }
}
