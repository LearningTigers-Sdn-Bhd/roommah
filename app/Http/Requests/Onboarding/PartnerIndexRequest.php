<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\Platform\PartnerStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PartnerIndexRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::enum(PartnerStatus::class)],
        ];
    }
}
