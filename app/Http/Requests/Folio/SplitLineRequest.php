<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SplitLineRequest extends FormRequest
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
            'parts' => ['required', 'array', 'min:2', 'max:20'],
            'parts.*.folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)],
            'parts.*.amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
