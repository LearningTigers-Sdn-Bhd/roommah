<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

final class TransportCrewRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'phone' => Input::optionalText($this->input('phone')),
            'works_for' => Input::optionalText($this->input('works_for')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $member = $this->route('transportCrewMember');
        $memberId = $member instanceof TransportCrewMember ? $member->id : null;

        return [
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $memberId): void {
                    $taken = TransportCrewMember::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($memberId !== null, fn ($query) => $query->whereKeyNot($memberId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another crew member already uses this name.'));
                    }
                },
            ],
            'phone' => ['bail', 'nullable', 'string', 'max:30', (new Phone)->country($this->region())->international()],
            'works_for' => ['nullable', 'string', 'max:60'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{name: string, phone: string|null, works_for: string|null, active: bool}
     */
    public function attributesToSave(?bool $currentlyActive = null): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'phone' => isset($validated['phone']) ? (new PhoneNumber((string) $validated['phone'], $this->region()))->formatE164() : null,
            'works_for' => isset($validated['works_for']) ? (string) $validated['works_for'] : null,
            'active' => array_key_exists('active', $validated) ? (bool) $validated['active'] : ($currentlyActive ?? true),
        ];
    }

    private function region(): string
    {
        $code = $this->property()->country_code;

        return $code !== null && $code !== '' ? $code : 'MY';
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
