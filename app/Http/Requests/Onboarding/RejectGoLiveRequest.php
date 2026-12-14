<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Enums\Onboarding\Step;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RejectGoLiveRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'max:2000'],
            'flags' => ['sometimes', 'array', 'list', 'max:10'],
            'flags.*' => ['required', 'string', 'distinct', Rule::enum(Step::class)->except(Step::Review)],
        ];
    }
}
