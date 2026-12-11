<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Services\Rooms\BedLabelGenerator;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

final class GenerateBedsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['prefix' => Input::optionalText($this->input('prefix'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();

        return [
            'count' => ['bail', 'required', 'integer', 'min:1', 'max:'.BedLabelGenerator::MAX_BEDS],
            'prefix' => ['nullable', 'string', 'max:10'],
            'room_ids' => ['nullable', 'list', 'max:200'],
            'room_ids.*' => [
                'bail', 'integer', 'distinct',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $usable = Room::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereHas('roomType', static fn ($query) => $query->where('sell_unit', SellUnit::Bed->value))
                        ->whereKey($value)
                        ->exists();

                    if (! $usable) {
                        $fail(__('Choose an active dorm room of this property.'));
                    }
                },
            ],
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
