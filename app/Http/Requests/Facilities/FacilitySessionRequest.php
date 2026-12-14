<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class FacilitySessionRequest extends FormRequest
{
    /** The settings permission is enforced by route middleware. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'string', 'date_format:H:i'],
            'ends_at' => ['required', 'string', 'date_format:H:i'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->hasAny(['starts_at', 'ends_at']) && $this->input('ends_at') <= $this->input('starts_at')) {
                $validator->errors()->add('ends_at', __('The session must end after it starts.'));
            }
        }];
    }

    /** @return array{starts_at: string, ends_at: string} */
    public function sessionAttributes(): array
    {
        return [
            'starts_at' => (string) $this->validated('starts_at'),
            'ends_at' => (string) $this->validated('ends_at'),
        ];
    }
}
