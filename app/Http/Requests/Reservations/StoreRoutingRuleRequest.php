<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Catalogues\TransactionCategory;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRoutingRuleRequest extends FormRequest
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
            'target_folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)->where('reservation_id', $reservation->id)],
            'reservation_unit_id' => ['nullable', 'integer', Rule::exists('reservation_units', 'id')->where('property_id', $property->id)->where('reservation_id', $reservation->id)],
            'category' => ['nullable', 'string', Rule::enum(TransactionCategory::class)],
            'transaction_code_id' => ['nullable', 'integer', Rule::exists('transaction_codes', 'id')->where('property_id', $property->id)->where('active', true)],
        ];
    }
}
