<?php

declare(strict_types=1);

namespace App\Http\Requests\Packages;

use Illuminate\Foundation\Http\FormRequest;

final class TourRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'rate_plan_id' => 'required|integer|min:1',
            'reservation_id' => 'required_without:event_id|prohibits:event_id|integer|min:1',
            'event_id' => 'required_without:reservation_id|integer|min:1',
            'booking_date' => 'required|date_format:Y-m-d',
            'starts_at' => 'required|date_format:H:i',
            'ends_at' => 'required|date_format:H:i|after:starts_at',
            'adults' => 'required|integer|between:1,99',
            'child_ages' => 'sometimes|array|list|max:30',
            'child_ages.*' => 'integer|between:0,17',
        ];
    }
}
