<?php

declare(strict_types=1);

namespace App\Enums\Catalogues;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PolicyScope: string
{
    case FirstNight = 'first_night';
    case WholeStay = 'whole_stay';
    case UnusedNights = 'unused_nights';
    case OneCharge = 'one_charge';

    public function label(): string
    {
        return match ($this) {
            self::FirstNight => __('First night'),
            self::WholeStay => __('Whole stay'),
            self::UnusedNights => __('Unused nights'),
            self::OneCharge => __('One charge'),
        };
    }

    /**
     * @return list<self>
     */
    public static function allowedFor(SystemTransactionCode $code): array
    {
        return match ($code) {
            SystemTransactionCode::NoShowRevenue,
            SystemTransactionCode::CancellationRevenue => [self::FirstNight, self::WholeStay],
            SystemTransactionCode::EarlyDepartureRevenue => [self::UnusedNights],
            SystemTransactionCode::LateCheckoutRevenue => [self::OneCharge],
            default => [],
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $scope): array => ['value' => $scope->value, 'label' => $scope->label()],
            self::cases(),
        );
    }
}
