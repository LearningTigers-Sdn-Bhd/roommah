<?php

declare(strict_types=1);

namespace App\Data\Reports;

use App\Enums\Reports\ColumnAlign;
use Spatie\LaravelData\Data;

/**
 * One column of a resolved layout: the code column plus whether it shows and the alignment that applies. A money
 * column puts the property currency in its heading.
 */
final class ReportLayoutColumnData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public ColumnAlign $align,
        public bool $visible,
        public ColumnAlign $defaultAlign,
        public bool $money = false,
    ) {}

    public static function fromColumn(ReportColumn $column, bool $visible, ?ColumnAlign $align = null): self
    {
        return new self($column->key, $column->label, $align ?? $column->align, $visible, $column->align, $column->money);
    }

    public function heading(?string $currency): string
    {
        return $this->money && $currency !== null && $currency !== '' ? "{$this->label} ({$currency})" : $this->label;
    }
}
