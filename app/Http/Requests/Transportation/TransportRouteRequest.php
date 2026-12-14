<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportVehicle;
use App\Services\Transportation\TransportFares;
use App\Support\Input;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class TransportRouteRequest extends FormRequest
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
            'place' => Input::text($this->input('place')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(TransportFares $fares): array
    {
        $property = $this->property();
        $route = $this->route('transportRoute');
        $route = $route instanceof TransportRoute ? $route : null;
        $mode = $route?->mode->value ?? (string) $this->input('mode');

        return [
            'mode' => [Rule::requiredIf($route === null), Rule::enum(TransportMode::class), function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                if (! in_array($value, array_map(static fn (TransportMode $mode): string => $mode->value, Transportation::modes($property)), true)) {
                    $fail(__('This mode is not on for this property.'));
                }
            }],
            'name' => [
                'required', 'string', 'max:60',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $route, $mode): void {
                    $taken = TransportRoute::query()
                        ->where('property_id', $property->id)
                        ->where('mode', $mode)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($route !== null, fn ($query) => $query->whereKeyNot($route->id))
                        ->exists();

                    if ($taken) {
                        $fail(__('Another route of this mode already uses this name.'));
                    }
                },
            ],
            'place' => ['required', 'string', 'max:120'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'per_person_charge_item_id' => ['nullable', 'integer', $this->fare($fares, $property, $route?->per_person_charge_item_id, ChargingUnit::PerGuest, __('Pick an available fare charged per guest.'))],
            'private_charge_item_id' => ['nullable', 'integer', $this->fare($fares, $property, $route?->private_charge_item_id, ChargingUnit::PerItem, __('Pick an available fare charged once per trip.'))],
            'default_vehicle_id' => ['nullable', 'integer', Rule::exists(TransportVehicle::class, 'id')->where('property_id', $property->id)->where('mode', $mode)->where('active', true)],
        ];
    }

    /**
     * @return array{name: string, place: string, minutes: int|null, seats: int|null, per_person_charge_item_id: int|null, private_charge_item_id: int|null, default_vehicle_id: int|null}
     */
    public function attributesToSave(): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();
        $nullableInt = static fn (string $key): ?int => isset($validated[$key]) ? (int) $validated[$key] : null;

        return [
            'name' => (string) $validated['name'],
            'place' => (string) $validated['place'],
            'minutes' => $nullableInt('minutes'),
            'seats' => $nullableInt('seats'),
            'per_person_charge_item_id' => $nullableInt('per_person_charge_item_id'),
            'private_charge_item_id' => $nullableInt('private_charge_item_id'),
            'default_vehicle_id' => $nullableInt('default_vehicle_id'),
        ];
    }

    public function mode(): TransportMode
    {
        return TransportMode::from((string) $this->validated('mode'));
    }

    /**
     * A save that keeps the fare the route already holds passes. Any other item must be an available fare of the unit.
     */
    private function fare(TransportFares $fares, Property $property, ?int $current, ChargingUnit $unit, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($fares, $property, $current, $unit, $message): void {
            if ((int) $value !== $current && ! $fares->fits($property, (int) $value, $unit)) {
                $fail($message);
            }
        };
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
