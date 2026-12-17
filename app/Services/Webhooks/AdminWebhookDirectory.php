<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Models\Property\Property;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookDeliveryAttempt;
use App\Models\Webhooks\WebhookEndpoint;
use App\Support\SearchPattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Every property's endpoints and deliveries, as the platform admin pages read them. Never the secret. */
final class AdminWebhookDirectory
{
    public const array STATES = ['on', 'off', 'disabled', 'failing'];

    /**
     * @param  array{search: string|null, state: string|null, property: int|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function endpoints(array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->matching($filters)
            ->when($filters['state'], fn (Builder $query, string $state) => $this->inState($query, $state))
            ->with('property:id,code,name')
            ->orderBy('property_id')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        $events = DB::table('webhook_endpoint_events')
            ->whereIn('webhook_endpoint_id', collect($page->items())->pluck('id'))
            ->orderBy('event')->get(['webhook_endpoint_id', 'event'])
            ->groupBy('webhook_endpoint_id');

        return $page->through(fn (WebhookEndpoint $endpoint): array => $this->endpointRow(
            $endpoint,
            $events->get($endpoint->id)?->pluck('event')->all() ?? [],
        ));
    }

    /**
     * @param  array<int, mixed>  $events
     * @return array<string, mixed>
     */
    private function endpointRow(WebhookEndpoint $endpoint, array $events): array
    {
        return [
            'id' => $endpoint->id,
            'name' => $endpoint->name,
            'url' => $endpoint->url,
            'isActive' => $endpoint->is_active,
            'disabledReason' => $endpoint->disabled_reason,
            'failingSince' => $endpoint->failing_since?->toIso8601String(),
            'propertyName' => $endpoint->property->name ?? __('All properties'),
            'events' => $events,
        ];
    }

    /** @return array<string, mixed> One endpoint as its own page shows it. */
    public function endpoint(WebhookEndpoint $endpoint): array
    {
        return $this->endpointRow($endpoint->load('property:id,code,name'), array_values($endpoint->subscribedEvents()));
    }

    /** @return array{sent: int, failed: int, lastDeliveredAt: string|null} The last 24 hours. */
    public function stats(WebhookEndpoint $endpoint): array
    {
        $recent = fn (): Builder => WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->where('created_at', '>=', now()->subDay());
        $last = WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->whereNotNull('delivered_at')->latest('delivered_at')->first(['delivered_at']);

        return [
            'sent' => $recent()->where('status', WebhookDeliveryStatus::Delivered->value)->count(),
            'failed' => $recent()->whereIn('status', [WebhookDeliveryStatus::Failed->value, WebhookDeliveryStatus::Refused->value])->count(),
            'lastDeliveredAt' => $last?->delivered_at?->toIso8601String(),
        ];
    }

    /** @return array{allProperties: list<array{value: string, label: string}>, events: list<array{value: string, label: string}>} */
    public function formOptions(): array
    {
        return [
            'allProperties' => $this->options(Property::query()),
            'events' => array_map(
                static fn (WebhookEvent $item): array => ['value' => $item->value, 'label' => $item->label()],
                WebhookEvent::subscribable(),
            ),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public function endpointOptions(): array
    {
        return array_values(WebhookEndpoint::query()->orderBy('name')->get(['id', 'name'])
            ->map(static fn (WebhookEndpoint $endpoint): array => ['value' => (string) $endpoint->id, 'label' => $endpoint->name])
            ->all());
    }

    /**
     * @param  array{status: WebhookDeliveryStatus|null, event: WebhookEvent|null, property: int|null, endpoint: int|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function deliveries(array $filters, int $perPage): LengthAwarePaginator
    {
        return WebhookDelivery::query()
            ->with(['property:id,code,name', 'endpoint:id,name'])
            ->when($filters['status'], fn (Builder $query, WebhookDeliveryStatus $status) => $query->where('status', $status->value))
            ->when($filters['event'], fn (Builder $query, WebhookEvent $event) => $query->where('event', $event->value))
            ->when($filters['property'], fn (Builder $query, int $id) => $query->where('property_id', $id))
            ->when($filters['endpoint'], fn (Builder $query, int $id) => $query->where('webhook_endpoint_id', $id))
            ->orderByDesc('id')
            ->paginate($perPage)->withQueryString()
            ->through($this->row(...));
    }

    /** @return array<string, mixed>|null One delivery with what was sent and every try. */
    public function detail(int $id, ?int $endpointId = null): ?array
    {
        $delivery = WebhookDelivery::query()->with(['property:id,code,name', 'endpoint:id,name,url'])
            ->when($endpointId, fn (Builder $query, int $endpoint) => $query->where('webhook_endpoint_id', $endpoint))
            ->find($id);

        if ($delivery === null) {
            return null;
        }

        return [
            ...$this->row($delivery),
            'eventId' => $delivery->event_id,
            'url' => $delivery->endpoint->url,
            'payload' => $delivery->payload,
            'tries' => $delivery->attempts()->orderBy('attempt')->get()
                ->map(static fn (WebhookDeliveryAttempt $try): array => [
                    'attempt' => $try->attempt,
                    'responseStatus' => $try->response_status,
                    'error' => $try->error,
                    'durationMs' => $try->duration_ms,
                    'attemptedAt' => $try->attempted_at->toIso8601String(),
                ])->all(),
        ];
    }

    /** @return list<array{value: string, label: string}> Properties that have at least one endpoint. */
    public function propertyOptions(): array
    {
        return $this->options(Property::query()->whereIn('id', WebhookEndpoint::query()->select('property_id')));
    }

    /**
     * @param  Builder<Property>  $query
     * @return list<array{value: string, label: string}>
     */
    private function options(Builder $query): array
    {
        return array_values($query
            ->orderBy('name')->get(['id', 'name'])
            ->map(static fn (Property $property): array => ['value' => (string) $property->id, 'label' => $property->name])
            ->all());
    }

    /**
     * @param  array{search: string|null, state: string|null, property: int|null}  $filters
     * @return Builder<WebhookEndpoint>
     */
    private function matching(array $filters): Builder
    {
        return WebhookEndpoint::query()
            ->when($filters['property'], fn (Builder $query, int $id) => $query->where('property_id', $id))
            ->when($filters['search'], function (Builder $query, string $term): void {
                $like = SearchPattern::contains($term);
                $query->where(fn (Builder $match) => $match->where('name', 'ilike', $like)->orWhere('url', 'ilike', $like));
            });
    }

    /**
     * @param  Builder<WebhookEndpoint>  $query
     * @return Builder<WebhookEndpoint>
     */
    private function inState(Builder $query, string $state): Builder
    {
        return match ($state) {
            'on' => $query->where('is_active', true)->whereNull('failing_since'),
            'failing' => $query->where('is_active', true)->whereNotNull('failing_since'),
            'off' => $query->where('is_active', false)->whereNull('disabled_at'),
            default => $query->where('is_active', false)->whereNotNull('disabled_at'),
        };
    }

    /** @return array<string, mixed> */
    private function row(WebhookDelivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'event' => $delivery->event->label(),
            'isTest' => $delivery->is_test,
            'status' => $delivery->status->value,
            'attempts' => $delivery->getAttribute('attempts'),
            'responseStatus' => $delivery->response_status,
            'error' => $delivery->getAttribute('error'),
            'createdAt' => $delivery->created_at?->toIso8601String(),
            'endpointName' => $delivery->endpoint->name,
            'propertyName' => $delivery->property->name ?? __('All properties'),
        ];
    }
}
