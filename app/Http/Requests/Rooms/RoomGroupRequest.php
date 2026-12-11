<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\RoomGroup;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

final class RoomGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Input::text($this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('roomGroup');
        $current = $current instanceof RoomGroup ? $current : null;

        return [
            'name' => [
                'bail', 'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $taken = RoomGroup::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof RoomGroup, static fn ($query) => $query->whereKeyNot($current->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another room group already uses this name. Use a different name.'));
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
