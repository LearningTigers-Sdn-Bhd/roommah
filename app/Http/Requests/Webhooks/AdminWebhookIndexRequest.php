<?php

declare(strict_types=1);

namespace App\Http\Requests\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Services\Webhooks\AdminWebhookDirectory;
use App\Support\PageSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters of both admin webhook pages: endpoints and deliveries. */
final class AdminWebhookIndexRequest extends FormRequest
{
    private const string ID = 'regex:/^[1-9][0-9]{0,17}$/';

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
            'search' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', Rule::in(AdminWebhookDirectory::STATES)],
            'status' => ['nullable', 'string', Rule::enum(WebhookDeliveryStatus::class)],
            'event' => ['nullable', 'string', Rule::enum(WebhookEvent::class)],
            'property' => ['nullable', self::ID],
            'endpoint' => ['nullable', self::ID],
            'delivery' => ['nullable', self::ID],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer'],
        ];
    }

    /** @return array{search: string|null, state: string|null, property: int|null} */
    public function endpointFilters(): array
    {
        return [
            'search' => $this->text('search'),
            'state' => $this->text('state'),
            'property' => $this->id('property'),
        ];
    }

    /** @return array{status: WebhookDeliveryStatus|null, event: WebhookEvent|null, property: int|null, endpoint: int|null} */
    public function deliveryFilters(): array
    {
        $status = $this->text('status');
        $event = $this->text('event');

        return [
            'status' => $status === null ? null : WebhookDeliveryStatus::from($status),
            'event' => $event === null ? null : WebhookEvent::from($event),
            'property' => $this->id('property'),
            'endpoint' => $this->id('endpoint'),
        ];
    }

    public function deliveryId(): ?int
    {
        return $this->id('delivery');
    }

    public function perPage(): int
    {
        return PageSize::from($this->integer('per_page'));
    }

    private function text(string $key): ?string
    {
        $value = $this->validated()[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function id(string $key): ?int
    {
        $value = $this->validated()[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
