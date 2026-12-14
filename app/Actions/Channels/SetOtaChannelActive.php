<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\OtaChannel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turn a channel on or off. A deactivated channel stays on existing connections and booking sources, and leaves the
 * connect picker. The locked Other row cannot be turned off.
 */
final class SetOtaChannelActive
{
    public function __invoke(User $admin, OtaChannel $channel, bool $active): bool
    {
        return DB::transaction(function () use ($admin, $channel, $active): bool {
            $channel = OtaChannel::query()->lockForUpdate()->findOrFail($channel->id);

            if ($channel->is_other || $active === $channel->is_active) {
                return false;
            }

            $channel->update(['is_active' => $active]);

            activity()
                ->performedOn($channel)
                ->causedBy($admin)
                ->event($active ? 'ota_channel.activated' : 'ota_channel.deactivated')
                ->log($active ? 'OTA channel turned on' : 'OTA channel turned off');

            return true;
        });
    }
}
