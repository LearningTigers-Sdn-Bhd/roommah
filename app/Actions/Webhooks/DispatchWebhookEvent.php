<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Jobs\Webhooks\DeliverWebhookDelivery;
use App\Models\Property\Property;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\WebhookPayloadBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Makes one delivery per active endpoint that hears the event. The event id comes from the subject, so the same
 * fact sent twice makes nothing new. Each delivery is queued after the transaction commits.
 */
final class DispatchWebhookEvent
{
    public function __construct(private readonly WebhookPayloadBuilder $payloads) {}

    /** @param  array<string, mixed>  $data */
    public function __invoke(Property $property, WebhookEvent $event, string $subject, array $data): void
    {
        $eventId = 'evt_'.substr(hash('sha256', $event->value.'|'.$subject), 0, 32);

        $endpoints = WebhookEndpoint::query()->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('property_id', $property->id)->orWhereNull('property_id'))
            ->whereIn('id', DB::table('webhook_endpoint_events')->where('event', $event->value)->select('webhook_endpoint_id'))
            ->get();

        foreach ($endpoints as $endpoint) {
            DB::transaction(function () use ($endpoint, $property, $event, $eventId, $data): void {
                $delivery = WebhookDelivery::query()->firstOrCreate(
                    ['webhook_endpoint_id' => $endpoint->id, 'event_id' => $eventId],
                    [
                        'property_id' => $property->id,
                        'event' => $event,
                        'payload' => $this->payloads->build($event, $eventId, $property, $data, false),
                        'is_test' => false,
                        'status' => WebhookDeliveryStatus::Pending,
                        'attempts' => 0,
                    ],
                );

                DeliverWebhookDelivery::dispatch($delivery->id)->afterCommit();
            });
        }
    }
}
