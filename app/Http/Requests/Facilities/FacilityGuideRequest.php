<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use App\Models\Facilities\FacilityGuide;
use App\Models\Property\Property;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class FacilityGuideRequest extends FormRequest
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

        $phone = $this->input('phone');
        if (is_string($phone)) {
            $this->merge(['phone' => Input::optionalText($phone)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        $record = $this->route('facilityGuide');
        $id = $record instanceof FacilityGuide ? $record->id : null;

        return [
            'name' => [
                'bail', 'required', 'string', 'max:60',
                function (string $attribute, string $value, Closure $fail) use ($property, $id): void {
                    $taken = FacilityGuide::query()->whereBelongsTo($property)
                        ->whereRaw('lower(name) = lower(?)', [$value])
                        ->when($id !== null, fn ($query) => $query->whereKeyNot($id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another guide already uses this name.'));
                    }
                },
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{name: string, phone: string|null, active?: bool} */
    public function attributesToSave(): array
    {
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'phone' => isset($validated['phone']) ? (string) $validated['phone'] : null,
            ...(isset($validated['active']) ? ['active' => (bool) $validated['active']] : []),
        ];
    }
}
