<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Data\Transportation\TransportLegData;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportDeparture;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportRun;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class TransportLegRequest extends FormRequest
{
    /** The `can:reservations.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'flight_number' => Input::optionalText($this->input('flight_number')),
            'note' => Input::optionalText($this->input('note')),
            'handover_note' => Input::optionalText($this->input('handover_note')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'charge_type' => ['required', Rule::enum(TransportChargeType::class)],
            'transport_route_id' => ['nullable', 'integer', Rule::exists(TransportRoute::class, 'id')->where('property_id', $property->id)->whereNull('deleted_at')],
            'transport_departure_id' => ['nullable', 'integer', Rule::exists(TransportDeparture::class, 'id')->where('property_id', $property->id)],
            'transport_run_id' => ['nullable', 'integer', Rule::exists(TransportRun::class, 'id')->where('property_id', $property->id)],
            'time' => ['nullable', 'date_format:H:i'],
            'part' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'flight_number' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
            'bags' => ['nullable', 'integer', 'min:0', 'max:99'],
            'note' => ['nullable', 'string', 'max:200'],
            'handover_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function legData(): TransportLegData
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return new TransportLegData(
            mode: TransportMode::from((string) $this->route('mode')),
            direction: TransportDirection::from((string) $this->route('direction')),
            chargeType: TransportChargeType::from((string) $validated['charge_type']),
            routeId: isset($validated['transport_route_id']) ? (int) $validated['transport_route_id'] : null,
            time: isset($validated['time']) ? (string) $validated['time'] : null,
            part: (int) ($validated['part'] ?? 1),
            flightNumber: isset($validated['flight_number']) ? (string) $validated['flight_number'] : null,
            bags: isset($validated['bags']) ? (int) $validated['bags'] : null,
            note: isset($validated['note']) ? (string) $validated['note'] : null,
            handoverNote: isset($validated['handover_note']) ? (string) $validated['handover_note'] : null,
            departureId: isset($validated['transport_departure_id']) ? (int) $validated['transport_departure_id'] : null,
            runId: isset($validated['transport_run_id']) ? (int) $validated['transport_run_id'] : null,
        );
    }
}
