<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Services\Guests\CountryOptions;
use Illuminate\Validation\Rule;

final class WalkInRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = [
            'nights' => ['required', 'integer', 'min:1', 'max:30'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'child_ages' => ['sometimes', 'array', 'list', 'max:20'],
            'child_ages.*' => ['integer', 'min:0', 'max:17'],
            'nationality' => ['required', 'string', Rule::in((new CountryOptions)->codes())],
        ];
        if ($this->routeIs('self-check-in.walk-in.hold')) {
            $rules += [
                'room_type_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
                'rate_plan_id' => ['required', 'integer', 'min:1', 'max:'.PHP_INT_MAX],
                'total' => ['required', 'string', 'regex:/\A[0-9]{1,10}\.[0-9]{2}\z/'],
                'name' => ['required', 'string', 'max:150'],
                'email' => ['required', 'string', 'email', 'max:150'],
                'phone' => ['required', 'string', 'max:30'],
            ];
        }

        return $rules;
    }
}
