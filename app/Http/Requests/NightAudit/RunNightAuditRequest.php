<?php

declare(strict_types=1);

namespace App\Http\Requests\NightAudit;

use Illuminate\Foundation\Http\FormRequest;

final class RunNightAuditRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'business_date_id' => ['required', 'integer', 'min:1', 'max:999999999999999999'],
            'force' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
            'resume_attempt' => ['sometimes', 'integer', 'min:1', 'max:2147483647', 'prohibits:force,reason'],
        ];
    }
}
