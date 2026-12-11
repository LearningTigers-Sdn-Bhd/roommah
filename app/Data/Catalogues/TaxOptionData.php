<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\Tax;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class TaxOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $enabled,
    ) {}

    public static function fromTax(Tax $tax): self
    {
        return new self($tax->id, $tax->name, $tax->enabled);
    }
}
