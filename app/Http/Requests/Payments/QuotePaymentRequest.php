<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QuotePaymentRequest extends FormRequest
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
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }
}
