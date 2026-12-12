<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum BillingMode: string
{
    case MasterPays = 'master_pays';
    case MasterPaysAll = 'master_pays_all';
    case EachPays = 'each_pays';

    public function label(): string
    {
        return match ($this) {
            self::MasterPays => __('Master folio pays'),
            self::MasterPaysAll => __('Master folio pays all'),
            self::EachPays => __('Each unit pays'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
            self::cases(),
        );
    }
}
