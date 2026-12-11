<?php

declare(strict_types=1);

namespace App\Data\Property;

use App\Models\Property\PropertyLicence;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PropertyLicenceData extends Data
{
    public function __construct(
        public int $id,
        public string $issuer,
        public string $number,
        public ?string $expires_on,
        public bool $show_on_documents,
        public int $position,
    ) {}

    public static function fromLicence(PropertyLicence $licence): self
    {
        return new self(
            id: $licence->id,
            issuer: $licence->issuer,
            number: $licence->number,
            expires_on: $licence->expires_on?->toDateString(),
            show_on_documents: $licence->show_on_documents,
            position: $licence->position,
        );
    }
}
