<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum MailActorType: string
{
    case System = 'system';
    case Property = 'property';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::System => __('System'),
            self::Property => __('Staff'),
            self::Admin => __('Platform admin'),
        };
    }
}
