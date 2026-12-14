<?php

declare(strict_types=1);

namespace App\Http\Requests\DoorLocks;

use Illuminate\Foundation\Http\FormRequest;

final class MapDoorLockRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['room_id' => ['present', 'nullable', 'integer', 'min:1']];
    }

    public function roomId(): ?int
    {
        $roomId = $this->validated('room_id');

        return $roomId === null ? null : (int) $roomId;
    }
}
