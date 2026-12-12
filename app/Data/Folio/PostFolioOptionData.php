<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PostFolioOptionData extends Data
{
    public function __construct(
        public ?int $id,
        public string $label,
        public ?int $unitId = null,
        public ?int $defaultUnitId = null,
    ) {}
}
