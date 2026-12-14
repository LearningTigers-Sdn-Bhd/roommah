<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;
use App\Models\Transportation\TransportVehicle;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class TransportVehicleRequest extends FormRequest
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
            'registration' => Input::optionalText($this->input('registration')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');
        $vehicle = $this->route('transportVehicle');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        $mode = $vehicle instanceof TransportVehicle ? $vehicle->mode->value : (string) $this->input('mode');
        $vehicleId = $vehicle instanceof TransportVehicle ? $vehicle->id : null;

        return [
            'mode' => [Rule::requiredIf(! $vehicle instanceof TransportVehicle), Rule::enum(TransportMode::class), function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                $allowed = array_map(static fn (TransportMode $mode): string => $mode->value, Transportation::modes($property));

                if (! in_array($value, $allowed, true)) {
                    $fail(__('This mode is not on for this property.'));
                }
            }],
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $vehicleId, $mode): void {
                    $taken = TransportVehicle::query()
                        ->where('property_id', $property->id)
                        ->where('mode', $mode)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($vehicleId !== null, fn ($query) => $query->whereKeyNot($vehicleId))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another vehicle of this mode already uses this name.'));
                    }
                },
            ],
            'registration' => ['nullable', 'string', 'max:30'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array{name: string, registration: string|null, seats: int|null, active: bool}
     */
    public function attributesToSave(?bool $currentlyActive = null): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'registration' => isset($validated['registration']) ? (string) $validated['registration'] : null,
            'seats' => isset($validated['seats']) ? (int) $validated['seats'] : null,
            'active' => array_key_exists('active', $validated) ? (bool) $validated['active'] : ($currentlyActive ?? true),
        ];
    }

    public function mode(): TransportMode
    {
        return TransportMode::from((string) $this->validated('mode'));
    }
}
