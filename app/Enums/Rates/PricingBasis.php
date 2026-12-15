<?php

declare(strict_types=1);

namespace App\Enums\Rates;

use App\Enums\Rooms\SellUnit;
use App\Features\BedRoomTypes;
use App\Features\Packages;
use App\Models\Property\Property;
use Laravel\Pennant\Feature;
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
    case Package = 'package';

    public function label(): string
    {
        return match ($this) {
            self::PerRoom => __('Per room'),
            self::PerGuest => __('Per guest'),
            self::PerBed => __('Per bed'),
            self::DayUse => __('Day use'),
            self::Package => __('Package'),
        };
    }

    /**
     * What plans with this basis sell: rooms or beds.
     */
    public function family(): string
    {
        return match ($this) {
            self::PerRoom, self::PerGuest, self::DayUse, self::Package => __('Room'),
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
            self::Package => true,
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
     * Why a plan with this basis is never sent to a channel, or null when it can be.
     */
    public function channelRefusal(): ?string
    {
        if ($this === self::Package) {
            return (string) __('Sell arrival-based packages through the package booking form.');
        }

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
        return array_values(array_filter(self::cases(), static fn (self $basis): bool => ($basis !== self::Package || Feature::for($property)->active(Packages::class)) && ($basis !== self::PerBed || Feature::for($property)->active(BedRoomTypes::class))));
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
