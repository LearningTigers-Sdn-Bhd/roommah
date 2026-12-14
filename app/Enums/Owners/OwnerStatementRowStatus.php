<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum OwnerStatementRowStatus: string
{
    case InProgress = 'in_progress';
    case NotIssued = 'not_issued';
    case Issued = 'issued';
    case OutOfDate = 'out_of_date';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => __('In progress'),
            self::NotIssued => __('Not issued'),
            self::Issued => __('Issued'),
            self::OutOfDate => __('Out of date'),
            self::Voided => __('Voided'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
