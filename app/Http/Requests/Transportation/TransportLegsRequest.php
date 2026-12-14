<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Data\Transportation\TransportLegData;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

final class TransportLegsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'legs' => ['required', 'array', 'list', 'max:100'],
            'legs.*' => ['required', 'array:unit,mode,direction,part,charge_type,transport_route_id,transport_departure_id,transport_run_id,time,flight_number,bags,note,handover_note'],
            'legs.*.unit' => ['required', 'integer', 'min:1'],
            'legs.*.mode' => ['required', Rule::enum(TransportMode::class)],
            'legs.*.direction' => ['required', Rule::enum(TransportDirection::class)],
            'legs.*.part' => ['required', 'integer', 'between:1,5'],
            'legs.*.charge_type' => ['present', 'nullable', Rule::enum(TransportChargeType::class)],
            'legs.*.transport_route_id' => ['nullable', 'integer', Rule::exists('transport_routes', 'id')->where('property_id', $property->id)->whereNull('deleted_at')],
            'legs.*.transport_departure_id' => ['nullable', 'integer', Rule::exists('transport_departures', 'id')->where('property_id', $property->id)],
            'legs.*.transport_run_id' => ['nullable', 'integer', Rule::exists('transport_runs', 'id')->where('property_id', $property->id)],
            'legs.*.time' => ['nullable', 'date_format:H:i'],
            'legs.*.flight_number' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
            'legs.*.bags' => ['nullable', 'integer', 'between:0,99'],
            'legs.*.note' => ['nullable', 'string', 'max:200'],
            'legs.*.handover_note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return list<array{unit: int, mode: TransportMode, direction: TransportDirection, part: int, data: TransportLegData|null}> */
    public function changes(): array
    {
        $changes = $seen = [];
        foreach ($this->validated('legs') as $index => $row) {
            $unit = (int) $row['unit'];
            $mode = TransportMode::from($row['mode']);
            $direction = TransportDirection::from($row['direction']);
            $part = (int) $row['part'];
            $key = "{$unit}:{$mode->value}:{$direction->value}:{$part}";
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(["legs.{$index}" => __('Send each room and transport part only once.')]);
            }
            $seen[$key] = true;
            $data = $row['charge_type'] === null ? null : new TransportLegData(
                $mode, $direction, TransportChargeType::from($row['charge_type']),
                routeId: isset($row['transport_route_id']) ? (int) $row['transport_route_id'] : null,
                time: $row['time'] ?? null, part: $part, flightNumber: $row['flight_number'] ?? null,
                bags: isset($row['bags']) ? (int) $row['bags'] : null, note: $row['note'] ?? null,
                handoverNote: $row['handover_note'] ?? null,
                departureId: isset($row['transport_departure_id']) ? (int) $row['transport_departure_id'] : null,
                runId: isset($row['transport_run_id']) ? (int) $row['transport_run_id'] : null,
            );
            $changes[] = ['unit' => $unit, 'mode' => $mode, 'direction' => $direction, 'part' => $part, 'data' => $data];
        }

        return $changes;
    }
}
