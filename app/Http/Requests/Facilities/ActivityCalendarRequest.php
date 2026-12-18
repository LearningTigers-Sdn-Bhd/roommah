<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use Illuminate\Foundation\Http\FormRequest;

final class ActivityCalendarRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'view' => ['nullable', 'in:day,week'],
        ];
    }
}
