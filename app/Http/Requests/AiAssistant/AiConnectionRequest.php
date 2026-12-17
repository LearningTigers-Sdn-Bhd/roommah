<?php

declare(strict_types=1);

namespace App\Http\Requests\AiAssistant;

use App\Http\Requests\SelfCheckIn\GuestRegistrationRequest;

final class AiConnectionRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->isMethod('DELETE') ? [] : ['name' => ['required', 'string', 'max:80'], 'expiry' => ['required', 'string', 'in:7,30,90,180,year,never']];
    }
}
