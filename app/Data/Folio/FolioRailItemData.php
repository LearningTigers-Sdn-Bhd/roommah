<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FolioRailItemData extends Data
{
    public function __construct(
        public string $key,
        public string $kind,
        public string $name,
        public ?string $subtitle,
        public ?string $status,
        public ?string $statusLabel,
        public ?string $balance,
    ) {}
}
