<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\Platform\SupportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StartSupportAccessRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:200'],
            'reason' => ['required', Rule::enum(SupportReason::class)],
        ];
    }
}
