<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\TaxWaiverReason;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WaiveGroupTaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        /** @var Reservation $reservation */
        $reservation = $this->route('reservation');

        return [
            'unit_ids' => ['required', 'array', 'min:1', 'max:200'],
            'unit_ids.*' => ['required', 'integer', Rule::exists('reservation_units', 'id')->where('property_id', $property->id)->where('reservation_id', $reservation->id)],
            'tax_id' => ['required', 'integer', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
            'reason' => ['required', 'string', Rule::enum(TaxWaiverReason::class)],
            'paid_to' => ['nullable', 'string', 'max:120', 'required_if:reason,'.TaxWaiverReason::PaidElsewhere->value],
            'reference' => ['required', 'string', 'max:120'],
        ];
    }
}
