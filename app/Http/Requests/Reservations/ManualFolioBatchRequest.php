<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ManualFolioBatchRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.-]{1,100}$/'],
            'expected_fingerprint' => ['nullable', 'string', 'size:64'],
            'rows' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'rows.*.key' => ['required', 'string', 'max:64', 'distinct:strict'],
            'rows.*.type' => ['required', 'string', Rule::enum(ManualRowType::class)],
            'rows.*.folio_id' => ['required', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)],
            'rows.*.service_date' => ['required', 'date_format:Y-m-d'],
            'rows.*.amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'rows.*.charge_item_id' => ['nullable', 'integer'],
            'rows.*.unit_id' => ['nullable', 'integer'],
            'rows.*.description' => ['nullable', 'string', 'max:200'],
            'rows.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'rows.*.tax_ids' => ['nullable', 'array', 'max:20'],
            'rows.*.tax_ids.*' => ['integer'],
            'rows.*.payment_method_id' => ['nullable', 'integer'],
            'rows.*.purpose' => ['nullable', 'string', Rule::enum(PaymentPurpose::class)],
            'rows.*.reference' => ['nullable', 'string', 'max:100'],
            'rows.*.payment_id' => ['nullable', 'integer'],
            'rows.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
