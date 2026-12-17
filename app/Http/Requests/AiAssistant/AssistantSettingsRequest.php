<?php

declare(strict_types=1);

namespace App\Http\Requests\AiAssistant;

use App\Enums\AiAssistant\AiScope;
use App\Http\Requests\SelfCheckIn\GuestRegistrationRequest;
use Illuminate\Validation\Rule;

final class AssistantSettingsRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return $this->routeIs('ai-assistant.admin.settings')
            ? ['active' => ['required', 'boolean'], 'scope' => ['required', Rule::enum(AiScope::class)], 'allowed' => ['required', 'boolean']]
            : ['scope' => ['required_with:enabled', Rule::enum(AiScope::class)->except(AiScope::Api)], 'enabled' => ['required_with:scope', 'boolean'],
                'monthly_cap_micros' => ['required', 'integer', 'min:0', 'max:1000000000'], 'openai_key' => ['sometimes', 'required', 'string', 'min:10', 'max:512']];
    }

    public function scope(): AiScope
    {
        return AiScope::from($this->validated('scope'));
    }
}
