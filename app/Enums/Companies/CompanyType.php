<?php

declare(strict_types=1);

namespace App\Enums\Companies;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CompanyType: string
{
    case Corporate = 'corporate';
    case TravelAgent = 'travel_agent';
    case Government = 'government';

    public function label(): string
    {
        return match ($this) {
            self::Corporate => __('Corporate'),
            self::TravelAgent => __('Travel agent'),
            self::Government => __('Government'),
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
