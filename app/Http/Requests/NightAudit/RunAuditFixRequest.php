<?php

declare(strict_types=1);

namespace App\Http\Requests\NightAudit;

use App\Enums\NightAudit\AuditFix;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class RunAuditFixRequest extends FormRequest
{
    /** @return array<string, list<string|Enum>> */
    public function rules(): array
    {
        return [
            'fix' => ['required', 'string', Rule::enum(AuditFix::class)],
            'unit_id' => ['sometimes', 'required', 'integer', 'min:1', 'max:999999999999999999'],
        ];
    }
}
