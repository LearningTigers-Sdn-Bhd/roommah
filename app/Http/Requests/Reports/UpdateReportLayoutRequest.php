<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The draft of a saved layout: the orientation and the full column list in order, each with its visibility and an
 * optional alignment. The keys are checked against the report by `ReportLayoutResolver`.
 */
class UpdateReportLayoutRequest extends ReportFiltersRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'orientation' => ['required', Rule::enum(PageOrientation::class)],
            'columns' => ['required', 'array', 'min:1', 'max:100'],
            'columns.*.key' => ['required', 'string', 'max:64'],
            'columns.*.visible' => ['required', 'boolean'],
            'columns.*.align' => ['nullable', Rule::enum(ColumnAlign::class)],
        ];
    }

    public function orientation(): PageOrientation
    {
        return PageOrientation::from((string) $this->validated('orientation'));
    }

    /**
     * @return list<array{key: string, visible: bool, align?: string|null}>
     */
    public function layoutColumns(): array
    {
        /** @var list<array{key: string, visible: bool, align?: string|null}> $columns */
        $columns = $this->validated('columns');

        return $columns;
    }
}
