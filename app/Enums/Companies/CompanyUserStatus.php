<?php

declare(strict_types=1);

namespace App\Enums\Companies;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The state of the link between a company portal login and a company at one property.
 */
#[TypeScript]
enum CompanyUserStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting to accept'),
            self::Active => __('Active'),
            self::Revoked => __('Revoked'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
