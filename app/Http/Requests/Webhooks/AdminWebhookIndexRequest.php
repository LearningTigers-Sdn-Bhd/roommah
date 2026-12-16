<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AdminWebhookIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPlatformAdmin() === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::enum(WebhookDeliveryStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function status(): ?WebhookDeliveryStatus
    {
        $value = $this->validated()['status'] ?? null;

        return is_string($value) && $value !== '' ? WebhookDeliveryStatus::from($value) : null;
    }
}
