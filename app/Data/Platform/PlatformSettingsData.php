<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Enums\Platform\MediaDisk;
use App\Models\Platform\PlatformSetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PlatformSettingsData extends Data
{
    public function __construct(
        public bool $requireGoLiveApproval,
        public MediaDisk $mediaDisk,
        public bool $r2Configured,
    ) {}

    public static function fromModel(PlatformSetting $setting): self
    {
        return new self(
            requireGoLiveApproval: $setting->require_go_live_approval,
            mediaDisk: $setting->media_disk,
            r2Configured: MediaDisk::R2->isConfigured(),
        );
    }
}
