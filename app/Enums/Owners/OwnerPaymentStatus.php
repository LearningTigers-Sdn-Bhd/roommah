<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum OwnerPaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Partial = 'partial';
    case Paid = 'paid';
    case OnHold = 'on_hold';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Processing => __('Processing'),
            self::Partial => __('Partially paid'),
            self::Paid => __('Paid'),
            self::OnHold => __('On hold'),
            self::Failed => __('Failed or returned'),
        };
    }

    /**
     * No row means Pending, so staff never record it.
     *
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Processing, self::Partial, self::Paid, self::OnHold, self::Failed];
    }

    /**
     * Whether money has left the operator, so an amount and a date are required.
     */
    public function isPayment(): bool
    {
        return $this === self::Paid || $this === self::Partial;
    }

    /**
     * Whether recording this status may follow the current one. A paid month changes only by being returned.
     */
    public function canFollow(?self $current): bool
    {
        return $current !== self::Paid || $this === self::Failed;
    }

    /**
     * Whether the status counts as money moving, so a statement with it cannot be voided.
     */
    public function holdsMoney(): bool
    {
        return in_array($this, [self::Processing, self::Partial, self::Paid], true);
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
