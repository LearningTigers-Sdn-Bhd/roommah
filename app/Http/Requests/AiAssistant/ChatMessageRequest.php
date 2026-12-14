<?php

declare(strict_types=1);

namespace App\Http\Requests\AiAssistant;

use App\Http\Requests\SelfCheckIn\GuestRegistrationRequest;

final class ChatMessageRequest extends GuestRegistrationRequest
{
    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return $this->isMethod('GET') ? $this->query() : parent::validationData();
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->isMethod('GET') ? ['thread_id' => ['sometimes', 'uuid']] : [
            'thread_id' => ['sometimes', 'nullable', 'uuid'],
            'message' => ['required', 'string', 'max:2000'],
            'handover' => ['sometimes', 'boolean'],
        ];
    }
}
