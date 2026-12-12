<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use App\Enums\Payments\PaymentPurpose;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePaymentRequest extends FormRequest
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
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('property_id', $property->id)],
            'purpose' => ['required', 'string', Rule::enum(PaymentPurpose::class)],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reference' => ['nullable', 'string', 'max:100'],
            'received_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.-]{1,200}$/'],
        ];
    }
}
