<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

final class RoomTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'description' => Input::optionalText($this->input('description')),
            'max_children' => $this->input('max_children') ?? 0,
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
        $current = $this->route('roomType');
        $current = $current instanceof RoomType ? $current : null;

        return [
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $taken = RoomType::query()
                        ->where('property_id', $property->id)
                        ->active()
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof RoomType, static fn ($query) => $query->whereKeyNot($current->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another active room type already uses this name. Use a different name.'));
                    }
                },
            ],
            'print_label' => ['sometimes', 'nullable', 'string', 'max:12'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sell_unit' => [
                'bail', 'required', 'string', Rule::enum(SellUnit::class),
                function (string $attribute, mixed $value, Closure $fail) use ($property, $current): void {
                    $unit = SellUnit::tryFrom((string) $value);
                    $kept = $current instanceof RoomType && $current->sell_unit === $unit;

                    if ($current instanceof RoomType && ! $kept && $current->rooms()->exists()) {
                        $fail(__(':name already has rooms. Move them to another room type before you change what it sells.', ['name' => $current->name]));

                        return;
                    }

                    if ($unit instanceof SellUnit && ! $kept && ! in_array($unit, SellUnit::availableFor($property), true)) {
                        $fail(__('Bed room types are not available yet. Sell this room type as a private room.'));
                    }
                },
            ],
            'max_adults' => ['required', 'integer', 'min:1', 'max:50'],
            'max_children' => ['required', 'integer', 'min:0', 'max:50'],
            'base_occupancy' => ['required', 'integer', 'min:1'],
            'smoking_allowed' => ['sometimes', 'boolean'],
            'pets_allowed' => ['sometimes', 'boolean'],
            'terms_document_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('terms_documents', 'id')
                    ->where('property_id', $property->id)
                    ->where('kind', 'registration_terms'),
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['max_adults', 'max_children', 'base_occupancy'])) {
                    return;
                }

                if ($this->integer('base_occupancy') > $this->integer('max_adults') + $this->integer('max_children')) {
                    $validator->errors()->add('base_occupancy', __('Guests included cannot be more than the maximum guests.'));
                }
            },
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
