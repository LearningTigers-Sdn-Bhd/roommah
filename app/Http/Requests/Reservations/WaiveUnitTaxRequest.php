<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\TaxWaiverReason;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WaiveUnitTaxRequest extends FormRequest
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

        return [
            'tax_ids' => ['required', 'array', 'min:1', 'max:20'],
            'tax_ids.*' => ['required', 'integer', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
            'reason' => ['required', 'string', Rule::enum(TaxWaiverReason::class)],
            'paid_to' => ['nullable', 'string', 'max:120', 'required_if:reason,'.TaxWaiverReason::PaidElsewhere->value],
            'reference' => ['required', 'string', 'max:120'],
        ];
    }
}
