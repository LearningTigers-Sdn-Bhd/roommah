<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Models\Property\Property;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminPropertyRowData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?PropertyType $type,
        public PropertyStatus $status,
        public ?string $city,
        public ?string $country_code,
        public ?string $owner_name,
        public ?string $partner_name,
        public string $created_at,
    ) {}

    public static function fromProperty(Property $property): self
    {
        return new self(
            id: $property->id,
            code: $property->code,
            name: $property->name,
            type: $property->type,
            status: $property->status,
            city: $property->city,
            country_code: $property->country_code,
            owner_name: $property->getAttribute('owner_name'),
            partner_name: $property->getAttribute('partner_name'),
            created_at: $property->created_at?->toIso8601String() ?? '',
        );
    }
}
