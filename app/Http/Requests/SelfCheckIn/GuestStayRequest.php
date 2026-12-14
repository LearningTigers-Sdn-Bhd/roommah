<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Enums\GuestRequests\GuestRequestType;
use Illuminate\Validation\Rule;

final class GuestStayRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => [$this->routeIs('self-check-in.refund-request') ? 'missing' : 'required', 'string', Rule::enum(GuestRequestType::class)],
            'details' => ['required', 'string', 'max:500'],
        ];
    }
}
