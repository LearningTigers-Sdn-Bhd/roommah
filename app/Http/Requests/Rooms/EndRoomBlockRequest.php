<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Rooms\RoomBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EndRoomBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A whole-room block sets the room's status when it ends. A bed block leaves the room as
     * it is, so its status is ignored.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $block = $this->route('roomBlock');
        $required = $block instanceof RoomBlock && $block->bed_id === null;

        return [
            'status' => [
                $required ? 'required' : 'nullable',
                'string',
                Rule::enum(HousekeepingStatus::class)->only([
                    HousekeepingStatus::Dirty,
                    HousekeepingStatus::Clean,
                ]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => __('Choose whether the room is Dirty or Clean.'),
        ];
    }

    public function status(): ?HousekeepingStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? HousekeepingStatus::tryFrom($status) : null;
    }
}
