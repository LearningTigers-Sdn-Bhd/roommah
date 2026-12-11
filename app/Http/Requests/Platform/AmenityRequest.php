<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add an amenity or change one. A new amenity takes its type from the category; a changed
 * one keeps its type, so its category must be of that type.
 */
final class AmenityRequest extends FormRequest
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
        $amenity = $this->route('amenity');
        $current = $amenity instanceof Amenity ? $amenity : null;
        $type = $current instanceof Amenity ? $current->type : null;

        $category = Rule::exists('amenity_categories', 'id');

        if ($type instanceof AmenityType) {
            $category->where('type', $type->value);
        }

        return [
            'name' => [
                'required', 'string', 'max:100', 'regex:/[A-Za-z0-9]/',
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    $type = $current instanceof Amenity
                        ? $current->type
                        : $this->resolvedCategory()?->type;

                    if (! $type instanceof AmenityType) {
                        return;
                    }

                    $taken = Amenity::query()
                        ->ofType($type)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($current instanceof Amenity, static fn ($query) => $query->whereKeyNot($current->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another amenity of this type already uses this name. Use a different name.'));
                    }
                },
            ],
            'amenity_category_id' => ['required', 'integer', $category],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => __('Use at least one letter or number.'),
            'amenity_category_id.required' => __('Choose a category.'),
            'amenity_category_id.exists' => __('Choose a category of the same type.'),
        ];
    }

    public function category(): AmenityCategory
    {
        return AmenityCategory::query()->findOrFail($this->integer('amenity_category_id'));
    }

    private function resolvedCategory(): ?AmenityCategory
    {
        $id = $this->integer('amenity_category_id');

        return $id > 0 ? AmenityCategory::query()->find($id) : null;
    }
}
