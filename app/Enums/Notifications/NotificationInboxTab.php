<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum NotificationInboxTab: string
{
    case All = 'all';
    case Unread = 'unread';
}
