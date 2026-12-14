<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use App\Models\Facilities\FacilityBoat;
use App\Models\Property\Property;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class FacilityBoatRequest extends FormRequest
{
    /** The settings permission is enforced by route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => Input::text($name)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $record = $this->route('facilityBoat');
        $id = $record instanceof FacilityBoat ? $record->id : null;

        return [
            'name' => [
                'bail', 'required', 'string', 'max:60',
                function (string $attribute, string $value, Closure $fail) use ($property, $id): void {
                    $taken = FacilityBoat::query()->whereBelongsTo($property)
                        ->whereRaw('lower(name) = lower(?)', [$value])
                        ->when($id !== null, fn ($query) => $query->whereKeyNot($id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another boat already uses this name.'));
                    }
                },
            ],
            'seats' => ['nullable', 'integer', 'min:1', 'max:999'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{name: string, seats: int|null, active?: bool} */
    public function attributesToSave(): array
    {
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'seats' => isset($validated['seats']) ? (int) $validated['seats'] : null,
            ...(isset($validated['active']) ? ['active' => (bool) $validated['active']] : []),
        ];
    }
}
