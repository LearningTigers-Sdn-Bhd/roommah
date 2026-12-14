<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use Illuminate\Foundation\Http\FormRequest;

final class StopCommissionPeriodRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['ends_on' => ['bail', 'required', 'string', 'date_format:Y-m-d']];
    }
}
