<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Catalogues\ChargeItem;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A Transport charge item seen as a fare. `usedByRoutes` counts the available routes that use it.
 */
#[TypeScript]
final class TransportFareData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ChargingUnit $chargingUnit,
        public ?string $price,
        public bool $active,
        public int $usedByRoutes,
    ) {}

    public static function fromItem(ChargeItem $item, int $usedByRoutes): self
    {
        return new self($item->id, $item->name, $item->charging_unit, $item->default_amount, $item->active, $usedByRoutes);
    }
}
