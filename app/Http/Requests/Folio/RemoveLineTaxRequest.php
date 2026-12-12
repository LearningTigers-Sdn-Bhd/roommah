<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RemoveLineTaxRequest extends FormRequest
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
            'tax_line_ids' => ['required', 'array', 'min:1', 'max:20'],
            'tax_line_ids.*' => ['required', 'integer', Rule::exists('folio_lines', 'id')->where('property_id', $property->id)],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
