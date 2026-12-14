<?php

declare(strict_types=1);

namespace App\Data\Facilities;

use App\Models\Facilities\FacilityBoat;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FacilityBoatData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $seats,
        public bool $active,
    ) {}

    public static function fromModel(FacilityBoat $boat): self
    {
        return new self($boat->id, $boat->name, $boat->seats, $boat->active);
    }
}
