<?php

declare(strict_types=1);

namespace App\Http\Requests\GuestRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class GuestRequestMetricsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'string', 'date_format:Y-m-d', 'after:0000-12-31'],
            'to' => ['sometimes', 'string', 'date_format:Y-m-d', 'after:0000-12-31'],
        ];
    }
}
