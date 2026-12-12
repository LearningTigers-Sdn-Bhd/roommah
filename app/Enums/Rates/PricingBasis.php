<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use App\Enums\Rooms\SellUnit;
use App\Features\BedRoomTypes;
use App\Models\Property\Property;
use App\Services\Rates\Pricing\PerBedPricing;
use App\Services\Rates\Pricing\PerGuestPricing;
use App\Services\Rates\Pricing\PerRoomPricing;
use App\Services\Rates\Pricing\StayPricing;
use Laravel\Pennant\Feature;
use LogicException;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * How a rate plan prices a stay. It decides which room types the plan can sell.
 */
#[TypeScript]
enum PricingBasis: string
{
    case PerRoom = 'per_room';
    case PerGuest = 'per_guest';
    case PerBed = 'per_bed';
    case DayUse = 'day_use';

    public function label(): string
    {
        return match ($this) {
            self::PerRoom => __('Per room'),
            self::PerGuest => __('Per guest'),
            self::PerBed => __('Per bed'),
            self::DayUse => __('Day use'),
        };
    }

    /**
     * What plans with this basis sell: rooms or beds.
     */
    public function family(): string
    {
        return match ($this) {
            self::PerRoom, self::PerGuest, self::DayUse => __('Room'),
            self::PerBed => __('Bed'),
        };
    }

    /**
     * Whether a plan with this basis can sell a room type with the given sell unit.
     */
    public function fits(SellUnit $sellUnit): bool
    {
        return match ($this) {
            self::PerRoom, self::PerGuest, self::DayUse => $sellUnit === SellUnit::Room,
            self::PerBed => $sellUnit === SellUnit::Bed,
        };
    }

    /**
     * Whether a plan with this basis prices children by property age group.
     */
    public function usesChildPrices(): bool
    {
        return $this === self::PerGuest;
    }

    /**
     * The nightly strategy class for this basis. Day use is priced by DayUsePricing instead.
     *
     * @return class-string<StayPricing>
     *
     * @throws LogicException
     */
    public function strategy(): string
    {
        return match ($this) {
            self::PerRoom => PerRoomPricing::class,
            self::PerGuest => PerGuestPricing::class,
            self::PerBed => PerBedPricing::class,
            self::DayUse => throw new LogicException('A Day use plan is priced by DayUsePricing, not by a nightly strategy.'),
        };
    }

    /**
     * Why a plan with this basis is never sent to a channel, or null when it can be.
     */
    public function channelRefusal(): ?string
    {
        return $this === self::DayUse ? (string) __('Day use plans are sold at the front desk only.') : null;
    }

    /**
     * The pricing bases a new rate plan may pick at the property. Per bed needs the BedRoomTypes feature;
     * a plan that already prices per bed keeps working while the feature is off.
     *
     * @return list<self>
     */
    public static function availableFor(Property $property): array
    {
        return Feature::for($property)->active(BedRoomTypes::class)
            ? self::cases()
            : array_values(array_filter(self::cases(), static fn (self $basis): bool => $basis !== self::PerBed));
    }

    /**
     * @param  list<self>|null  $available
     * @return list<array{value: string, label: string}>
     */
    public static function options(?array $available = null): array
    {
        return array_map(
            static fn (self $basis): array => ['value' => $basis->value, 'label' => $basis->label()],
            $available ?? self::cases(),
        );
    }
}
