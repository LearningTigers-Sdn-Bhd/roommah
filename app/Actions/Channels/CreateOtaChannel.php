<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\OtaChannel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Add an OTA to the platform list, at the end. The code is the lower-case name with each run of other characters turned
 * into an underscore ("Trip.com" gives trip_com). It never changes afterwards. Returns null when the code is empty or
 * already taken.
 */
final class CreateOtaChannel
{
    public function __invoke(User $admin, string $name, ?string $channexCode = null): ?OtaChannel
    {
        return DB::transaction(function () use ($admin, $name, $channexCode): ?OtaChannel {
            $code = Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString();

            if ($code === '' || $code === 'other' || OtaChannel::query()->where('code', $code)->exists()) {
                return null;
            }

            $channel = OtaChannel::query()->create([
                'code' => $code,
                'name' => trim($name),
                'channex_code' => filled($channexCode) ? trim((string) $channexCode) : null,
                'sort_order' => ((int) OtaChannel::query()->max('sort_order')) + 1,
                'is_active' => true,
                'is_other' => false,
            ]);

            activity()
                ->performedOn($channel)
                ->causedBy($admin)
                ->event('ota_channel.created')
                ->withProperties(['code' => $code, 'name' => $channel->name])
                ->log('OTA channel added');

            return $channel;
        });
    }
}
