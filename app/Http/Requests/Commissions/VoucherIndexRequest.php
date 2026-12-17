<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use App\Enums\Commissions\PayoutVoucherStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VoucherIndexRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(PayoutVoucherStatus::class)],
        ];
    }
}
