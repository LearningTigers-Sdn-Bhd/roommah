<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use Illuminate\Foundation\Http\FormRequest;

final class VoucherAdjustmentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'amount' => ['bail', 'required', 'decimal:0,2', 'not_in:0,0.0,0.00,-0,-0.0,-0.00', 'min:-1000000', 'max:1000000'],
            'reason' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
