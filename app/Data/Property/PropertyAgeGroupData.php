<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Models\Property\PropertyAgeGroup;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertyAgeGroupData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
        public int $min_age,
        public int $max_age,
    ) {}

    public static function fromAgeGroup(PropertyAgeGroup $group): self
    {
        return new self(
            id: $group->id,
            label: $group->label,
            min_age: $group->min_age,
            max_age: $group->max_age,
        );
    }
}
