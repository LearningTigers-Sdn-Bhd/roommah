<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use Illuminate\Validation\Rule;

/** A new endpoint from the admin page may name one property, or none for all of them. */
final class AdminWebhookStoreRequest extends WebhookEndpointRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')]];
    }
}
