<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\OtaChannel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rename a channel and set its Channex adapter code. The code stays the same, so existing rows keep their channel.
 * Returns false for the locked Other row or an unchanged name.
 */
final class UpdateOtaChannel
{
    public function __invoke(User $admin, OtaChannel $channel, string $name, ?string $channexCode = null): bool
    {
        return DB::transaction(function () use ($admin, $channel, $name, $channexCode): bool {
            $channel = OtaChannel::query()->lockForUpdate()->findOrFail($channel->id);

            if ($channel->is_other) {
                return false;
            }

            $name = trim($name);
            $code = filled($channexCode) ? trim((string) $channexCode) : null;

            if ($channel->name === $name && $channel->channex_code === $code) {
                return true;
            }

            $previousName = $channel->name;
            $channel->update(['name' => $name, 'channex_code' => $code]);

            activity()
                ->performedOn($channel)
                ->causedBy($admin)
                ->event('ota_channel.updated')
                ->withProperties(['from' => $previousName, 'to' => $name, 'channex_code' => $code])
                ->log('OTA channel updated');

            return true;
        });
    }
}
