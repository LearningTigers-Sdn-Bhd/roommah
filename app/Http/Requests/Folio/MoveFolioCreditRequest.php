<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveFolioCreditRequest extends FormRequest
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
            'moves' => ['required', 'array', 'min:1', 'max:50'],
            'moves.*.folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)],
            'moves.*.amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.-]{1,200}$/'],
        ];
    }
}
