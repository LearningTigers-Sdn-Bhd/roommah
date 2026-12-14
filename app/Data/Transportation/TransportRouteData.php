<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Transportation\TransportRoute;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransportRouteData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
        public string $name,
        public string $place,
        public ?int $minutes,
        public ?int $seats,
        public ?int $perPersonChargeItemId,
        public ?int $privateChargeItemId,
        public ?int $defaultVehicleId,
        public bool $active,
    ) {}

    public static function fromModel(TransportRoute $route): self
    {
        return new self(
            $route->id, $route->mode, $route->name, $route->place, $route->minutes, $route->seats,
            $route->per_person_charge_item_id, $route->private_charge_item_id, $route->default_vehicle_id, $route->active,
        );
    }
}
