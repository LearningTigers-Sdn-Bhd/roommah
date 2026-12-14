<?php

declare(strict_types=1);

namespace App\Data\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Transportation\TransportVehicle;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TransportVehicleData extends Data
{
    public function __construct(
        public int $id,
        public TransportMode $mode,
        public string $name,
        public ?string $registration,
        public ?int $seats,
        public bool $active,
    ) {}

    public static function fromModel(TransportVehicle $vehicle): self
    {
        return new self($vehicle->id, $vehicle->mode, $vehicle->name, $vehicle->registration, $vehicle->seats, $vehicle->active);
    }
}
