<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetPartnerStatus
{
    public function __invoke(User $actor, Partner $partner, PartnerStatus $target): void
    {
        DB::transaction(function () use ($actor, $partner, $target): void {
            $locked = Partner::query()->lockForUpdate()->findOrFail($partner->id);

            if (! $locked->status->canTransitionTo($target) || ($locked->status === PartnerStatus::Invited && $target === PartnerStatus::Active)) {
                throw ActionRefused::because(__('This partner cannot move to that status. Refresh the partner list.'), 'partner_status_refused');
            }

            if ($target === PartnerStatus::Revoked) {
                $locked->invitation()->whereNull('closed_at')->update(['closed_at' => now()]);
            }

            if ($locked->user !== null) {
                $locked->user->forceFill(['deactivated_at' => $target === PartnerStatus::Suspended ? now() : null, 'remember_token' => null])->save();
            }

            $locked->update(['status' => $target]);

            activity()->causedBy($actor)->event('partner.'.$target->value)
                ->withProperties(['partner_id' => $locked->id])->log('Partner status changed');
        });
    }
}
