<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use App\Enums\Webhooks\WebhookEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WebhookEndpointRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2048', 'starts_with:https://'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in(array_map(fn (WebhookEvent $event): string => $event->value, WebhookEvent::subscribable()))],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{name: string, url: string, events: list<string>, is_active: bool} */
    public function endpointInput(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'url' => (string) $this->validated('url'),
            'events' => array_values((array) $this->validated('events')),
            'is_active' => $this->boolean('is_active', true),
        ];
    }
}
