<?php

declare(strict_types=1);

namespace App\Services\Platform;

use App\Models\Platform\PlatformSetting;
use Illuminate\Support\Facades\Cache;

final class PlatformSettings
{
    public const string CACHE_KEY = 'platform_settings';

    public function current(): PlatformSetting
    {
        /** @var array<string, mixed> $attributes */
        $attributes = Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => PlatformSetting::query()->findOrFail(1)->getAttributes(),
        );

        return (new PlatformSetting)->newFromBuilder($attributes);
    }
}
