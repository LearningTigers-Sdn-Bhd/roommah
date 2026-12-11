<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * The rooms ticked on the rooms page for a bulk action.
 */
class BulkRoomsRequest extends FormRequest
{
    public const MAX_ROOMS = 200;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'room_ids' => ['bail', 'required', 'list', 'min:1', 'max:'.self::MAX_ROOMS],
            'room_ids.*' => ['bail', 'integer', 'distinct'],
        ];
    }

    /**
     * The ticked rooms in room order, archived ones included so the action can list them. An id
     * that is not a room of the property is a tampered request, so it is a 404.
     *
     * @return Collection<int, Room>
     */
    public function rooms(): Collection
    {
        /** @var list<int> $ids */
        $ids = array_map(intval(...), (array) $this->validated('room_ids'));

        $rooms = $this->property()->rooms()
            ->whereIn('id', $ids)
            ->ordered()
            ->get();

        abort_if($rooms->count() !== count($ids), 404);

        return $rooms;
    }

    protected function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
