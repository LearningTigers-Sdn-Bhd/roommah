<?php

declare(strict_types=1);

namespace App\Enums\Onboarding;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum Step: string
{
    case Basics = 'basics';
    case CheckIn = 'check-in-essentials';
    case Team = 'team';
    case RoomTypes = 'room-types';
    case Rooms = 'rooms';
    case Taxes = 'taxes';
    case PaymentMethods = 'payment-methods';
    case Companies = 'companies';
    case BasicRate = 'basic-rate';
    case ChargeItems = 'charge-items';
    case Discounts = 'discounts';
    case Review = 'review';

    public function label(): string
    {
        return match ($this) {
            self::Basics => __('Basics'),
            self::CheckIn => __('Check-in essentials'),
            self::Team => __('Team'),
            self::RoomTypes => __('Room types'),
            self::Rooms => __('Rooms'),
            self::Taxes => __('Taxes'),
            self::PaymentMethods => __('Payment methods'),
            self::Companies => __('Companies'),
            self::BasicRate => __('Basic rate'),
            self::ChargeItems => __('Charge items'),
            self::Discounts => __('Discounts'),
            self::Review => __('Review'),
        };
    }

    public function required(): bool
    {
        return match ($this) {
            self::Basics, self::CheckIn, self::RoomTypes, self::Rooms,
            self::Taxes, self::PaymentMethods, self::BasicRate => true,
            default => false,
        };
    }

    public function skippable(): bool
    {
        return $this === self::Taxes || (! $this->required() && $this !== self::Review);
    }

    /** @return list<self> */
    public function dependencies(): array
    {
        return match ($this) {
            self::Basics, self::Review => [],
            self::Rooms => [self::RoomTypes],
            self::BasicRate => [self::RoomTypes, self::Taxes],
            self::ChargeItems => [self::Taxes],
            default => [self::Basics],
        };
    }

    /** @return list<string> */
    public function settingsRoutes(): array
    {
        return match ($this) {
            self::Basics => ['property.settings.profile', 'property.settings.general'],
            self::CheckIn => ['property.settings.general', 'property.settings.registration-card.general', 'property.settings.registration-card.terms'],
            self::Team => ['property.settings.staff.index', 'property.settings.staff.invited'],
            self::RoomTypes => ['rooms.room-types.index'],
            self::Rooms => ['rooms.rooms.index'],
            self::Taxes => ['catalogues.taxes.index', 'catalogues.room-revenue.index'],
            self::PaymentMethods => ['catalogues.payment-methods.index'],
            self::Companies => ['finance.city-ledger.companies.index'],
            self::BasicRate => ['settings.rate-plans.index', 'rates.calendar.bulk'],
            self::ChargeItems => ['catalogues.charge-items.index'],
            self::Discounts => ['catalogues.discounts.index'],
            self::Review => [],
        };
    }
}
