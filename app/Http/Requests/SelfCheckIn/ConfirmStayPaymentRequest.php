<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

final class ConfirmStayPaymentRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'order_id' => ['required', 'string', 'regex:/\Aorder_[A-Za-z0-9_]{1,80}\z/'],
            'payment_id' => ['required', 'string', 'regex:/\Apay_[A-Za-z0-9_]{1,80}\z/'],
            'signature' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ];
    }
}
