<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use App\Enums\Webhooks\WebhookEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A test send, optionally shaped as one of the endpoint's events. */
final class AdminWebhookTestRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['event' => ['nullable', 'string', Rule::enum(WebhookEvent::class)]];
    }

    public function event(): WebhookEvent
    {
        $event = $this->validated('event');

        return is_string($event) ? WebhookEvent::from($event) : WebhookEvent::Test;
    }
}
