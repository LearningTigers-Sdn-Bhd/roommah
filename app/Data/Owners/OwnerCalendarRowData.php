<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerCalendarRowData extends Data
{
    /**
     * @param  list<OwnerCalendarCellData>  $cells
     */
    public function __construct(
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public array $cells,
    ) {}
}
