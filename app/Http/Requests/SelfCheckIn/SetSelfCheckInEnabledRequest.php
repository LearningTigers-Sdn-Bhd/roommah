<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use Illuminate\Foundation\Http\FormRequest;

final class SetSelfCheckInEnabledRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['enabled' => ['required', 'boolean']];
    }

    public function enabled(): bool
    {
        return (bool) $this->validated('enabled');
    }
}
