<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertySummaryData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public PropertyStatus $status,
    ) {}

    public static function fromProperty(Property $property): self
    {
        return new self(
            code: $property->code,
            name: $property->name,
            status: $property->status,
        );
    }
}
