<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One tax row of the room revenue posting preview. A null amount means the tax does not apply to that guest.
 */
#[TypeScript]
final class RoomRevenuePreviewLineData extends Data
{
    public function __construct(
        public int $taxId,
        public string $name,
        public bool $inclusive,
        public ?string $localAmount,
        public ?string $foreignAmount,
    ) {}
}
