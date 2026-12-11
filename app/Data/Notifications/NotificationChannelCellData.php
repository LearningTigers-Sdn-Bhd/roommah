<?php

declare(strict_types=1);

namespace App\Data\Notifications;

use App\Enums\Notifications\NotificationChannel;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NotificationChannelCellData extends Data
{
    public function __construct(
        public NotificationChannel $channel,
        public bool $supported,
        public bool $mandatory,
        public bool $enabled,
        public bool $disabledByProperty,
    ) {}
}
