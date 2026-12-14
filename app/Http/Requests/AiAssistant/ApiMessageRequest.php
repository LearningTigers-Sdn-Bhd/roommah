<?php

declare(strict_types=1);

namespace App\Http\Requests\AiAssistant;

use Illuminate\Foundation\Http\FormRequest;

final class ApiMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...$this->getInputSource()->all(), 'request_key' => $this->header('Idempotency-Key')];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['thread_id' => ['sometimes', 'nullable', 'uuid'], 'message' => ['required', 'string', 'max:2000'],
            'handover' => ['sometimes', 'boolean'], 'request_key' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9._:-]{1,100}\z/']];
    }
}
