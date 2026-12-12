<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Models\Property\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class MergeGuestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'duplicate_id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                'max:999999999999999999',
                Rule::exists('guests', 'id')->where('property_id', $property->id),
            ],
        ];
    }
}
