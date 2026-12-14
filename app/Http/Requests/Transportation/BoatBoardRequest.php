<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BoatBoardRequest extends FormRequest
{
    /** The route middleware checks property access, the boat feature and reservation permission. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'direction' => ['nullable', Rule::in(['both', 'in', 'out', 'other'])],
            ...($this->routeIs('boats.manifest') ? [
                'format' => ['nullable', Rule::in(['json', 'csv', 'xlsx', 'pdf'])],
                'rowKeys' => ['nullable', 'array', 'list', 'max:200'],
                'rowKeys.*' => ['required', 'integer', 'min:1'],
            ] : []),
        ];
    }

    public function boardDate(): ?string
    {
        /** @var string|null $date */
        $date = $this->validated('date');

        return $date;
    }

    /** @return 'both'|'in'|'out'|'other' */
    public function direction(): string
    {
        /** @var 'both'|'in'|'out'|'other' $direction */
        $direction = $this->validated('direction') ?? 'both';

        return $direction;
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
