<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Models\Property\Property;
use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

final class GuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach (GuestProfileRules::FIELDS as $field) {
            if ($this->exists($field)) {
                $cleaned[$field] = Input::optionalText($this->input($field));
            }
        }

        if ($cleaned !== []) {
            $this->merge($cleaned);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...GuestProfileRules::for($this->phoneRegion()),
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['bail', 'required', 'string', 'max:50'],
        ];
    }

    /**
     * The profile fields for the model, with the phone number in E.164.
     *
     * @return array<string, mixed>
     */
    public function profileAttributes(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->safe()->except(['tags']);

        return GuestProfileRules::attributes($validated, $this->phoneRegion());
    }

    /**
     * @return list<string>
     */
    public function tagNames(): array
    {
        /** @var array<int|string, string> $tags */
        $tags = $this->validated('tags') ?? [];

        return array_values($tags);
    }

    /**
     * Numbers typed without a country code are read as the property's country.
     */
    private function phoneRegion(): string
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property->country_code ?? 'MY';
    }
}
