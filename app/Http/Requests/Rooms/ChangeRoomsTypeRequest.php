<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Rooms\RoomType;

/**
 * The ticked rooms and the active room type they move to.
 */
final class ChangeRoomsTypeRequest extends BulkRoomsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'room_type_id' => [
                'bail', 'required', 'integer',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $active = $this->property()->roomTypes()
                        ->whereNull('archived_at')
                        ->whereKey($value)
                        ->exists();

                    if (! $active) {
                        $fail(__('Choose an active room type of this property.'));
                    }
                },
            ],
        ];
    }

    public function roomType(): RoomType
    {
        return $this->property()->roomTypes()->findOrFail($this->integer('room_type_id'));
    }
}
