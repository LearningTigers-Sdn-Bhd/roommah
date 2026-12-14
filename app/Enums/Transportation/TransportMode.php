<?php

declare(strict_types=1);

namespace App\Enums\Transportation;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Boats and land transfers are two modes of one Transportation module on one set of tables.
 */
#[TypeScript]
enum TransportMode: string
{
    case Boat = 'boat';
    case Road = 'road';

    public function label(): string
    {
        return match ($this) {
            self::Boat => __('Boat'),
            self::Road => __('Transfer'),
        };
    }

    public function featureLabel(): string
    {
        return match ($this) {
            self::Boat => __('Boats'),
            self::Road => __('Land transfers'),
        };
    }

    /**
     * The charge types a leg of this mode may have.
     *
     * @return list<TransportChargeType>
     */
    public function chargeTypes(): array
    {
        return match ($this) {
            self::Boat => [TransportChargeType::PerPerson, TransportChargeType::Private, TransportChargeType::Own],
            self::Road => [TransportChargeType::PerPerson, TransportChargeType::Private, TransportChargeType::Included],
        };
    }

    /**
     * A boat sets the room's expected time. A van does not, because a boat may follow it.
     */
    public function setsUnitTime(): bool
    {
        return $this === self::Boat;
    }

    public function perPersonPriceLabel(): string
    {
        return $this === self::Boat ? __('Scheduled boat') : __('Shared');
    }

    public function privatePriceLabel(): string
    {
        return $this === self::Boat ? __('Charter') : __('Private vehicle');
    }
}
