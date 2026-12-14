<?php

declare(strict_types=1);

namespace App\Http\Requests\EInvoice;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

final class SubmitMonthlySummaryRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['month' => ['required', 'date_format:Y-m']];
    }

    public function month(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m', (string) $this->validated('month'), 'Asia/Kuala_Lumpur')->startOfMonth();
    }
}
