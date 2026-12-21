<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Models\Property\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RateBulkRequest extends FormRequest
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
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'plan' => ['nullable', 'integer', 'min:1', 'max:999999999999999999', Rule::exists('rate_plans', 'id')->where('property_id', $property->id)],
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
