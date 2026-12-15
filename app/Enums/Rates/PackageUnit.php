<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a package price counts: each adult guest, or the room. */
#[TypeScript]
enum PackageUnit: string
{
    case PerGuest = 'per_guest';
    case PerRoom = 'per_room';

    public function label(): string
    {
        return match ($this) {
            self::PerGuest => __('Per guest'),
            self::PerRoom => __('Per room'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(static fn (self $unit): array => ['value' => $unit->value, 'label' => $unit->label()], self::cases());
    }
}
