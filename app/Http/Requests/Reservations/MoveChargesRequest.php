<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveChargesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'target_folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)],
            'line_ids' => ['nullable', 'array', 'max:201'],
            'line_ids.*' => ['required', 'integer', Rule::exists('folio_lines', 'id')->where('property_id', $property->id)],
            'future_rules' => ['nullable', 'array', 'max:50'],
            'future_rules.*.reservation_unit_id' => ['nullable', 'integer'],
            'future_rules.*.category' => ['nullable', 'string'],
            'future_rules.*.transaction_code_id' => ['nullable', 'integer'],
        ];
    }
}
