<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class RoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'number' => Input::text($this->input('number')),
            'room_group_id' => Input::optionalText($this->input('room_group_id')),
        ]);

        if ($this->has('print_label')) {
            $printLabel = Input::optionalText($this->input('print_label'));

            $this->merge(['print_label' => is_string($printLabel) ? mb_strtoupper($printLabel) : $printLabel]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('room');
        $current = $current instanceof Room ? $current : null;

        return [
            'number' => [
                'bail', 'required', 'string', 'max:30',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $taken = Room::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereRaw('lower(number) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof Room, static fn ($query) => $query->whereKeyNot($current->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another active room already uses this number. Use a different number.'));
                    }
                },
            ],
            'print_label' => ['sometimes', 'nullable', 'string', 'max:12'],
            'room_type_id' => [
                'bail', 'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $type = $property->roomTypes()->whereKey($value)->first();

                    if ($type === null) {
                        $fail(__('Choose a room type of this property.'));

                        return;
                    }

                    $kept = $current instanceof Room && $current->room_type_id === $type->id;

                    if (! $kept && $type->archived_at !== null) {
                        $fail(__(':name is archived. Choose an active room type.', ['name' => $type->name]));

                        return;
                    }

                    if (! $kept && $type->sell_unit === SellUnit::Room && $current instanceof Room && $current->beds()->exists()) {
                        $fail(__('Room :number has beds. Choose a room type that sells beds.', ['number' => $current->number]));
                    }
                },
            ],
            'room_group_id' => ['nullable', 'integer', Rule::exists(RoomGroup::class, 'id')->where('property_id', $property->id)],
        ];
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
