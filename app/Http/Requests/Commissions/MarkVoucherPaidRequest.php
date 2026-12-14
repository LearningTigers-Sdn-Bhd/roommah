<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use App\Services\Commissions\PayoutCycle;
use Illuminate\Foundation\Http\FormRequest;

final class MarkVoucherPaidRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'paid_on' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.now(PayoutCycle::TIME_ZONE)->toDateString()],
            'paid_reference' => ['required', 'string', 'max:100'],
        ];
    }
}
