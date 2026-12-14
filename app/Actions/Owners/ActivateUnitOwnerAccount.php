<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Features\UnitOwners;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class ActivateUnitOwnerAccount
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Turns a single-use invitation into an owner login. The owner chooses the password. The email comes from the
     * invitation, never from the form. The link row is locked and the token is cleared in the same transaction, so a
     * second use of the same link finds nothing.
     */
    public function __invoke(string $token, string $name, string $password): User
    {
        try {
            return DB::transaction(fn (): User => $this->activate(hash('sha256', $token), $name, $password));
        } catch (QueryException $exception) {
            throw ($exception->errorInfo[0] ?? null) === '23505' ? $this->unavailable() : $exception;
        }
    }

    private function activate(string $hash, string $name, string $password): User
    {
        $link = UnitOwnerUser::query()->where('token_hash', $hash)->with(['property', 'unitOwner'])->lockForUpdate()->first();

        if (! $link instanceof UnitOwnerUser || ! $link->isUsable() || $link->user_id !== null
            || $link->unitOwner->archived_at !== null
            || $link->property->status !== PropertyStatus::Live
            || ! Feature::for($link->property)->active(UnitOwners::class)
            || User::query()->whereRaw('lower(email) = ?', [$link->email])->exists()) {
            throw $this->unavailable();
        }

        $user = new User(['name' => trim($name), 'email' => $link->email, 'password' => $password]);
        $user->forceFill(['is_unit_owner' => true, 'email_verified_at' => now()])->save();

        $link->forceFill([
            'user_id' => $user->id,
            'status' => UnitOwnerLinkStatus::Active,
            'accepted_at' => now(),
            'token_hash' => null,
            'expires_at' => null,
        ])->save();

        ($this->log)($link->unitOwner, $user, $link->property_id, 'unit-owner.login-activated', 'Unit owner account activated', ['link_id' => $link->id]);

        return $user;
    }

    private function unavailable(): ActionRefused
    {
        return ActionRefused::because(__('This invitation link is invalid or has expired. Ask the property for a new invitation.'), 'invitation_unavailable');
    }
}
