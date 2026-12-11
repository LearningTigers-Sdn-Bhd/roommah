<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NotificationPreferenceRowData extends Data
{
    /**
     * @param  list<NotificationChannelCellData>  $cells
     */
    public function __construct(
        public NotificationType $type,
        public string $label,
        public string $description,
        public string $group,
        public string $icon,
        public array $cells,
    ) {}
}
