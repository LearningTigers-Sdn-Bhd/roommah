<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use Illuminate\Foundation\Http\FormRequest;

final class RatePlanCompanySwitchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'at_desk' => ['required', 'boolean'],
            'in_portal' => ['required', 'boolean'],
        ];
    }
}
