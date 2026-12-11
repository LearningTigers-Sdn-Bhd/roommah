<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum NotificationChannel: string
{
    case Mail = 'mail';
    case Database = 'database';

    public function label(): string
    {
        return match ($this) {
            self::Mail => __('Email'),
            self::Database => __('In-app'),
        };
    }
}
