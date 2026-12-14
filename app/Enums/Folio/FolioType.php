<?php

declare(strict_types=1);

namespace App\Enums\Folio;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FolioType: string
{
    case Master = 'master';
    case Unit = 'unit';
    case ThirdParty = 'third_party';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Master => __('Master'),
            self::Unit => __('Unit'),
            self::ThirdParty => __('Third party'),
            self::Event => __('Event'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
