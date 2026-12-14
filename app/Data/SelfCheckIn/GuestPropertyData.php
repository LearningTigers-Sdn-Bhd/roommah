<?php

declare(strict_types=1);

namespace App\Data\SelfCheckIn;

use App\Models\Property\Property;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GuestPropertyData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
    ) {}

    public static function fromProperty(Property $property): self
    {
        return new self($property->code, $property->name);
    }
}
