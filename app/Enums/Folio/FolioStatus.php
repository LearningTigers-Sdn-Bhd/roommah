<?php

declare(strict_types=1);

namespace App\Enums\Folio;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum FolioStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Closed => __('Closed'),
            self::Voided => __('Voided'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Open => [self::Closed, self::Voided],
            self::Closed => [self::Open],
            self::Voided => [],
        }, true);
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
