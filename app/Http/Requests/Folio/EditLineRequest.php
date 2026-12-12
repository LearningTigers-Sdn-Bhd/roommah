<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Data\Folio\EditLineData;
use Illuminate\Foundation\Http\FormRequest;

final class EditLineRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'string', 'regex:/\A\d{1,10}(\.\d{1,2})?\z/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'tax_ids' => ['present', 'array', 'list', 'max:20'],
            'tax_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'reason' => [$this->routeIs('reservations.folios.lines.edit') ? 'required' : 'nullable', 'string', 'max:500'],
            'idempotency_key' => [$this->routeIs('reservations.folios.lines.edit') ? 'required' : 'nullable', 'string', 'uuid'],
        ];
    }

    public function edit(): EditLineData
    {
        return new EditLineData(
            trim((string) $this->validated('description')),
            (string) $this->validated('amount'),
            (int) $this->validated('quantity'),
            array_values(array_map(intval(...), $this->validated('tax_ids'))),
        );
    }
}
