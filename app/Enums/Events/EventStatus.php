<?php

declare(strict_types=1);

namespace App\Enums\Events;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Tentative holds bookings without blocking. Closing the event folio completes a Confirmed event; reopening it confirms again. */
#[TypeScript]
enum EventStatus: string
{
    case Tentative = 'tentative';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Tentative => __('Tentative'),
            self::Confirmed => __('Confirmed'),
            self::Completed => __('Completed'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Tentative => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Completed, self::Cancelled],
            self::Completed => [self::Confirmed],
            self::Cancelled => [],
        }, true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function newEventOptions(): array
    {
        return array_map(
            static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            [self::Tentative, self::Confirmed],
        );
    }
}
