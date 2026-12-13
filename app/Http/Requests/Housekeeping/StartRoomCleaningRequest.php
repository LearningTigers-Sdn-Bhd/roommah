<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use App\Enums\Staff\PermissionEnum;
use App\Models\Rooms\Room;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StartRoomCleaningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $room = $this->route('room');
        abort_unless($room instanceof Room, 404);
        $needsPick = $this->user()?->can(PermissionEnum::HousekeepingEditTimes->value)
            && $room->status?->assigned_to === null;

        return [
            'housekeeper_id' => [$needsPick ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }
}
