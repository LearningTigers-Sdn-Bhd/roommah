<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum UnitStatus: string
{
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Confirmed'),
            self::CheckedIn => __('Checked in'),
            self::CheckedOut => __('Checked out'),
            self::Cancelled => __('Cancelled'),
            self::NoShow => __('No-show'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Confirmed => [self::CheckedIn, self::Cancelled, self::NoShow],
            self::CheckedIn => [self::CheckedOut],
            self::CheckedOut => [],
            self::Cancelled, self::NoShow => [self::Confirmed],
        }, true);
    }

    public function canUndoCheckIn(): bool
    {
        return $this === self::CheckedIn;
    }

    public function canUndoCheckOut(): bool
    {
        return $this === self::CheckedOut;
    }

    public function hasEnded(): bool
    {
        return in_array($this, [self::CheckedOut, self::Cancelled, self::NoShow], true);
    }

    public function holdsInventory(): bool
    {
        return in_array($this, [self::Confirmed, self::CheckedIn, self::CheckedOut], true);
    }

    /**
     * @return list<self>
     */
    public static function holdingInventory(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $status): bool => $status->holdsInventory()));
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
