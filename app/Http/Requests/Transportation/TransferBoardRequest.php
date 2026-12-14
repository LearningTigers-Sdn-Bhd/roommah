<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransferBoardRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            ...($this->routeIs('transfers.manifest') ? [
                'format' => ['nullable', Rule::in(['json', 'csv', 'xlsx', 'pdf'])],
                'rowKeys' => ['nullable', 'array', 'list', 'max:200'],
                'rowKeys.*' => ['required', 'integer', 'min:1'],
            ] : [
                'view' => ['nullable', Rule::in(['list', 'vans'])],
            ]),
        ];
    }

    public function boardDate(): ?string
    {
        /** @var string|null $date */
        $date = $this->validated('date');

        return $date;
    }

    public function boardView(): string
    {
        return (string) ($this->validated('view') ?? 'list');
    }

    public function manifestFormat(): string
    {
        return (string) ($this->validated('format') ?? 'json');
    }

    /** @return non-empty-list<int>|null */
    public function rowKeys(): ?array
    {
        /** @var list<int|numeric-string> $keys */
        $keys = $this->validated('rowKeys') ?? [];

        return $keys === [] ? null : array_map(intval(...), $keys);
    }
}
