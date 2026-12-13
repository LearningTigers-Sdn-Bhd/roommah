<?php

declare(strict_types=1);

namespace App\Enums\GuestRequests;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GuestRequestType: string
{
    case Housekeeping = 'housekeeping';
    case Maintenance = 'maintenance';
    case Complaint = 'complaint';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Housekeeping => __('Housekeeping'),
            self::Maintenance => __('Maintenance'),
            self::Complaint => __('Complaint'),
            self::Other => __('Other'),
        };
    }

    public function needsInHouseStay(): bool
    {
        return $this === self::Housekeeping || $this === self::Maintenance;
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
