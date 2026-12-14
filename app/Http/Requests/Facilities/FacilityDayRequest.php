<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use Illuminate\Foundation\Http\FormRequest;

final class FacilityDayRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['date' => ['required', 'date_format:Y-m-d', 'not_regex:/^0000-/']];
    }
}
