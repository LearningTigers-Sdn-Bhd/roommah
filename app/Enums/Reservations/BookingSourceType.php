<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum BookingSourceType: string
{
    case Direct = 'direct';
    case Ota = 'ota';
    case Company = 'company';
    case WalkIn = 'walk_in';
    case BookingEngine = 'booking_engine';

    public function label(): string
    {
        return match ($this) {
            self::Direct => __('Direct'),
            self::Ota => __('OTA'),
            self::Company => __('Company / Travel agent'),
            self::WalkIn => __('Walk-in'),
            self::BookingEngine => __('Booking Engine'),
        };
    }

    public function staffCanAdd(): bool
    {
        return in_array($this, [self::Direct, self::Ota], true);
    }

    public function listOrder(): int
    {
        return match ($this) {
            self::Direct => 1,
            self::Ota => 2,
            self::Company => 3,
            self::WalkIn => 4,
            self::BookingEngine => 5,
        };
    }

    public function requiresOtaChannel(): bool
    {
        return $this === self::Ota;
    }

    public function requiresExternalReference(): bool
    {
        return $this === self::Ota;
    }

    public function requiresCompany(): bool
    {
        return $this === self::Company;
    }

    public function isWalkIn(): bool
    {
        return $this === self::WalkIn;
    }

    public function isBookingEngine(): bool
    {
        return $this === self::BookingEngine;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            array_values(array_filter(self::cases(), static fn (self $type): bool => $type->staffCanAdd())),
        );
    }
}
