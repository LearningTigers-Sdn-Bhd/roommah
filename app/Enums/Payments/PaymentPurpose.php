<?php

declare(strict_types=1);

namespace App\Enums\Payments;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PaymentPurpose: string
{
    case Advance = 'advance';
    case Settlement = 'settlement';
    case SecurityDeposit = 'security_deposit';

    public function label(): string
    {
        return match ($this) {
            self::Advance => __('Advance'),
            self::Settlement => __('Settlement'),
            self::SecurityDeposit => __('Security deposit'),
        };
    }

    public function folioRowLabel(): ?string
    {
        return $this === self::Settlement ? null : $this->label();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $purpose): array => ['value' => $purpose->value, 'label' => $purpose->label()],
            self::cases(),
        );
    }
}
