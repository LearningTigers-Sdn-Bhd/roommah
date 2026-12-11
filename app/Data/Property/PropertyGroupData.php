<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Models\Property\Property;
use App\Models\Property\PropertyGroup;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertyGroupData extends Data
{
    /**
     * @param  list<PropertySummaryData>  $properties
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $properties,
    ) {}

    public static function fromGroup(PropertyGroup $group): self
    {
        return new self(
            id: $group->id,
            name: $group->name,
            properties: array_values(array_map(
                static fn (Property $property): PropertySummaryData => PropertySummaryData::fromProperty($property),
                $group->properties->all(),
            )),
        );
    }
}
