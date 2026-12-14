<?php

declare(strict_types=1);

namespace App\Http\Requests\DoorLocks;

use Illuminate\Foundation\Http\FormRequest;

final class ConnectDoorLocksRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function username(): string
    {
        return (string) $this->validated('username');
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
