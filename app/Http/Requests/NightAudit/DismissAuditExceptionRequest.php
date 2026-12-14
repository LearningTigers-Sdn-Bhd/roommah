<?php

declare(strict_types=1);

namespace App\Http\Requests\NightAudit;

use Illuminate\Foundation\Http\FormRequest;

final class DismissAuditExceptionRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
