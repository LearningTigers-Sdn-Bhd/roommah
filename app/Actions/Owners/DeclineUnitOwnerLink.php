<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeclineUnitOwnerLink
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    public function __invoke(User $user, UnitOwnerUser $pending): void
    {
        DB::transaction(function () use ($user, $pending): void {
            $link = UnitOwnerUser::query()->where('user_id', $user->id)->with('unitOwner')->lockForUpdate()->find($pending->id);

            if (! $link instanceof UnitOwnerUser || $link->status !== UnitOwnerLinkStatus::Pending) {
                throw ActionRefused::because(__('This invitation is no longer available.'), 'invitation_unavailable');
            }

            $link->forceFill(['status' => UnitOwnerLinkStatus::Revoked, 'revoked_at' => now(), 'token_hash' => null])->save();

            ($this->log)($link->unitOwner, $user, $link->property_id, 'unit-owner.link-declined', 'Unit owner link declined', ['link_id' => $link->id]);
        });
    }
}
