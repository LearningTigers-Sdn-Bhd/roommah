<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reports\ColumnAlign;
use Spatie\LaravelData\Data;

/**
 * One column of a report. The key is stable: a saved layout refers to it, so renaming one is a layout migration. A
 * money column shows plain amounts; its heading carries the property currency (`ADR (MYR)`).
 */
final class ReportColumn extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public ColumnAlign $align,
        public bool $defaultVisible = true,
        public bool $money = false,
    ) {}
}
