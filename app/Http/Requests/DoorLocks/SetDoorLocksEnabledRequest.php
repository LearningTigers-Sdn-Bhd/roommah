<?php

declare(strict_types=1);

namespace App\Http\Requests\DoorLocks;

use Illuminate\Foundation\Http\FormRequest;

final class SetDoorLocksEnabledRequest extends FormRequest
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
