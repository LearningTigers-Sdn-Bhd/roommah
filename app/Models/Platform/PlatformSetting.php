<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Enums\Platform\MediaDisk;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Single-row (id = 1) table of platform-wide settings.
 *
 * @property int $id
 * @property bool $require_go_live_approval
 * @property MediaDisk $media_disk
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['require_go_live_approval', 'media_disk'])]
final class PlatformSetting extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'require_go_live_approval' => 'boolean',
            'media_disk' => MediaDisk::class,
        ];
    }
}
