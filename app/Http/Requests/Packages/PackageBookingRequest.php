<?php

declare(strict_types=1);

namespace App\Http\Requests\Packages;

use Illuminate\Foundation\Http\FormRequest;

final class PackageBookingRequest extends FormRequest
{
    /** @return array<string,string> */
    public function rules(): array
    {
        return [
            'rate_plan_id' => 'required|integer|min:1',
            'arrival' => 'required|date_format:Y-m-d',
            'guest_id' => 'required|integer|min:1',
            'rooms' => 'required|array|list|min:1|max:30',
            'rooms.*' => 'array:room_type_id,adults,child_ages,partner_rooms',
            'rooms.*.room_type_id' => 'required|integer|min:1',
            'rooms.*.adults' => 'required|integer|between:1,99',
            'rooms.*.child_ages' => 'sometimes|array|list|max:30',
            'rooms.*.child_ages.*' => 'integer|between:0,17',
            'rooms.*.partner_rooms' => 'sometimes|array|max:30',
            'rooms.*.partner_rooms.*' => 'integer|min:1',
            'activity_ids' => 'sometimes|array|list|max:100',
            'activity_ids.*' => 'integer|distinct|min:1',
        ];
    }
}
