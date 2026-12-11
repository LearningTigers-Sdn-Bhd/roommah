<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use App\Services\Rooms\RoomNumberGenerator;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * One room generator run: a typed list or a block of floors. The room type is fixed per run.
 */
final class GenerateRoomsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'mode' => Input::text($this->input('mode')),
            'room_group_id' => Input::optionalText($this->input('room_group_id')),
        ]);

        if ($this->input('mode') === RoomNumberGenerator::MODE_LIST) {
            $this->merge(['list' => Input::text($this->input('list'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $floors = $this->input('mode') === RoomNumberGenerator::MODE_FLOORS;

        return [
            'mode' => ['bail', 'required', 'string', Rule::in([RoomNumberGenerator::MODE_LIST, RoomNumberGenerator::MODE_FLOORS])],
            'room_type_id' => [
                'bail', 'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $active = RoomType::query()
                        ->where('property_id', $property->id)
                        ->whereNull('archived_at')
                        ->whereKey($value)
                        ->exists();

                    if (! $active) {
                        $fail(__('Choose an active room type of this property.'));
                    }
                },
            ],
            'room_group_id' => ['nullable', 'integer', Rule::exists(RoomGroup::class, 'id')->where('property_id', $property->id)],
            'list' => $floors ? ['exclude'] : ['bail', 'required', 'string', 'max:2000'],
            'floor_from' => $floors ? ['bail', 'required', 'integer', 'min:1', 'max:99'] : ['exclude'],
            'floor_to' => $floors ? ['bail', 'required', 'integer', 'min:1', 'max:99'] : ['exclude'],
            'room_from' => $floors ? ['bail', 'required', 'string', 'regex:/^\d{1,4}$/'] : ['exclude'],
            'room_to' => $floors ? ['bail', 'required', 'string', 'regex:/^\d{1,4}$/'] : ['exclude'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $generator = new RoomNumberGenerator;

                if ($this->mode() === RoomNumberGenerator::MODE_FLOORS) {
                    $this->checkFloors($validator, $generator);

                    return;
                }

                $parsed = $generator->parseList((string) $this->input('list'));

                if ($parsed['error'] !== null) {
                    $validator->errors()->add('list', $parsed['error']);
                }
            },
        ];
    }

    public function mode(): string
    {
        return (string) $this->input('mode');
    }

    /**
     * @return array<string, mixed>
     */
    public function generatorInput(): array
    {
        return $this->safe()->except(['mode', 'room_type_id', 'room_group_id']);
    }

    private function checkFloors(Validator $validator, RoomNumberGenerator $generator): void
    {
        if ((int) $this->input('room_to') < (int) $this->input('room_from')) {
            $validator->errors()->add('room_to', __('The last room must not be lower than the first.'));

            return;
        }

        if ((int) $this->input('floor_to') < (int) $this->input('floor_from')) {
            $validator->errors()->add('floor_to', __('The last floor must not be lower than the first.'));

            return;
        }

        if ($generator->size(RoomNumberGenerator::MODE_FLOORS, $this->generatorInput()) > RoomNumberGenerator::MAX_ROOMS) {
            $validator->errors()->add('room_to', __('Create at most :max rooms at a time.', ['max' => RoomNumberGenerator::MAX_ROOMS]));

            return;
        }

        // Floor 1 room 11 and floor 11 room 1 are both "111" without zero padding.
        $numbers = array_column($generator->generate(RoomNumberGenerator::MODE_FLOORS, $this->generatorInput()), 'number');

        if ($numbers !== array_unique($numbers)) {
            $validator->errors()->add('room_to', __('Some numbers would repeat. Write the first room with a leading zero, like 01.'));
        }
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
