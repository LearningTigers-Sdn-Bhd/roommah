<?php

declare(strict_types=1);

namespace App\Data\Facilities;

use App\Models\Facilities\FacilityGuide;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FacilityGuideData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $phone,
        public bool $active,
    ) {}

    public static function fromModel(FacilityGuide $guide): self
    {
        return new self($guide->id, $guide->name, $guide->phone, $guide->active);
    }
}
