<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\Platform\MediaDisk;
use App\Models\Platform\PlatformSetting;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class UpdatePlatformSettings
{
    public function __invoke(?bool $requireGoLiveApproval = null, ?MediaDisk $mediaDisk = null): PlatformSetting
    {
        $settings = DB::transaction(function () use ($requireGoLiveApproval, $mediaDisk): PlatformSetting {
            $settings = PlatformSetting::query()->lockForUpdate()->findOrFail(1);

            $updates = array_filter([
                'require_go_live_approval' => $requireGoLiveApproval,
                'media_disk' => $mediaDisk,
            ], static fn (mixed $value): bool => $value !== null);

            if ($updates !== []) {
                $settings->fill($updates);

                if ($settings->isDirty()) {
                    $settings->save();
                }
            }

            return $settings;
        });

        Cache::forget(PlatformSettings::CACHE_KEY);

        return $settings;
    }
}
