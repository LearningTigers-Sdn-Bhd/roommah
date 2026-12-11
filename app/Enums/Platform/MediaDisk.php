<?php

declare(strict_types=1);

namespace App\Enums\Platform;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum MediaDisk: string
{
    case Local = 'local';
    case R2 = 'r2';

    public function label(): string
    {
        return match ($this) {
            self::Local => __('This server'),
            self::R2 => __('Cloudflare R2'),
        };
    }

    public function diskName(): string
    {
        return $this->value;
    }

    public function isConfigured(): bool
    {
        if ($this === self::Local) {
            return true;
        }

        return filled(config('filesystems.disks.r2.key'))
            && filled(config('filesystems.disks.r2.secret'))
            && filled(config('filesystems.disks.r2.bucket'))
            && filled(config('filesystems.disks.r2.endpoint'));
    }
}
