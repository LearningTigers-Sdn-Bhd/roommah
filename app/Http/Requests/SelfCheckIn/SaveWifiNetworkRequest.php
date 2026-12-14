<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

final class SaveWifiNetworkRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ssid' => ['required', 'string', 'max:32'],
            'password' => ['present', 'nullable', 'string', 'max:128'],
            'active' => ['required', 'boolean'],
        ];
    }
}
