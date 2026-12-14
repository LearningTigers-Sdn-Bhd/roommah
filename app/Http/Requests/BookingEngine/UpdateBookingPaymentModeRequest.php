<?php

declare(strict_types=1);

namespace App\Http\Requests\BookingEngine;

use App\Enums\Payments\PaymentMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateBookingPaymentModeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['payment_mode' => ['required', Rule::enum(PaymentMode::class)]];
    }
}
