<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Models\Property\Property;
use App\Models\Reports\ReportLayout;
use App\Models\Reports\ReportLayoutColumn;
use Illuminate\Validation\ValidationException;

/**
 * Merges the saved layout of a property with the columns the report class defines. With no stored row the code defaults
 * apply. Stored columns keep their order; a column added in code later goes right after the column before it in code
 * order (first when it has none) with its default visibility. A stored key the report no longer has is ignored.
 */
final class ReportLayoutResolver
{
    public function resolve(Property $property, ReportDefinition $report): ReportLayoutData
    {
        $layout = ReportLayout::query()
            ->where('property_id', $property->id)
            ->where('report_key', $report->key()->value)
            ->with('columns')
            ->first();

        if ($layout === null) {
            return $this->defaults($property, $report);
        }

        return $this->merge($layout->orientation, array_values($layout->columns->all()), $report->columns($property));
    }

    /**
     * The layout the code defines: the default orientation and the columns in their default order.
     */
    public function defaults(Property $property, ReportDefinition $report): ReportLayoutData
    {
        return new ReportLayoutData(
            $report->defaultOrientation(),
            array_map(
                static fn (ReportColumn $column): ReportLayoutColumnData => ReportLayoutColumnData::fromColumn($column, $column->defaultVisible),
                $report->columns($property),
            ),
        );
    }

    /**
     * @param  list<ReportLayoutColumn>  $stored
     * @param  list<ReportColumn>  $codeColumns
     */
    public function merge(PageOrientation $orientation, array $stored, array $codeColumns): ReportLayoutData
    {
        /** @var array<string, ReportColumn> $byKey */
        $byKey = [];
        $previousInCode = [];
        $previous = null;

        foreach ($codeColumns as $column) {
            $byKey[$column->key] = $column;
            $previousInCode[$column->key] = $previous;
            $previous = $column->key;
        }

        $columns = [];

        foreach ($stored as $row) {
            $column = $byKey[$row->column_key] ?? null;

            if ($column !== null) {
                $columns[] = ReportLayoutColumnData::fromColumn($column, $row->is_visible, $row->align);
                unset($byKey[$row->column_key]);
            }
        }

        foreach ($byKey as $column) {
            $data = ReportLayoutColumnData::fromColumn($column, $column->defaultVisible);
            array_splice($columns, $this->newColumnPosition($columns, $previousInCode[$column->key]), 0, [$data]);
        }

        return new ReportLayoutData($orientation, $columns);
    }

    /**
     * @param  list<ReportLayoutColumnData>  $columns
     */
    private function newColumnPosition(array $columns, ?string $previousKey): int
    {
        if ($previousKey === null) {
            return 0;
        }

        foreach ($columns as $index => $column) {
            if ($column->key === $previousKey) {
                return $index + 1;
            }
        }

        return count($columns);
    }

    /**
     * Builds a layout from a draft list, which must hold exactly the columns of the report, each once, with at least one
     * visible. Used to check a layout before it is saved or previewed.
     *
     * @param  list<array{key: string, visible: bool, align?: string|null}>  $draft
     *
     * @throws ValidationException
     */
    public function fromDraft(Property $property, ReportDefinition $report, PageOrientation $orientation, array $draft): ReportLayoutData
    {
        $columns = $report->columns($property);
        $codeKeys = array_map(static fn (ReportColumn $column): string => $column->key, $columns);
        $draftKeys = array_map(static fn (array $item): string => $item['key'], $draft);

        $sameSet = count($draftKeys) === count($codeKeys)
            && array_diff($draftKeys, $codeKeys) === []
            && array_diff($codeKeys, $draftKeys) === []
            && count(array_unique($draftKeys)) === count($draftKeys);

        if (! $sameSet) {
            throw ValidationException::withMessages(['columns' => __('The columns do not match the report. Reload the page and try again.')]);
        }

        if (! in_array(true, array_column($draft, 'visible'), true)) {
            throw ValidationException::withMessages(['columns' => __('Show at least one column.')]);
        }

        $byKey = array_column($columns, null, 'key');
        $layoutColumns = [];

        foreach ($draft as $item) {
            $layoutColumns[] = ReportLayoutColumnData::fromColumn(
                $byKey[$item['key']],
                $item['visible'],
                ColumnAlign::tryFrom((string) ($item['align'] ?? '')),
            );
        }

        return new ReportLayoutData($orientation, $layoutColumns);
    }
}
