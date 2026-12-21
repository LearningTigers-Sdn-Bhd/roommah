<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Exceptions\ActionRefused;
use App\Jobs\Webhooks\DeliverWebhookDelivery;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\WebhookPayloadBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Sends a made-up event in the real payload shape. Nothing about a real guest is in it. */
final class SendTestWebhook
{
    public function __construct(private readonly WebhookPayloadBuilder $payloads) {}

    public function __invoke(User $actor, ?Property $property, int $endpointId, WebhookEvent $event = WebhookEvent::Test): WebhookDelivery
    {
        $endpoint = WebhookEndpoint::query()->where('property_id', $property?->id)->whereKey($endpointId)->firstOrFail();
        if ($event !== WebhookEvent::Test && ! in_array($event->value, $endpoint->subscribedEvents(), true)) {
            throw ActionRefused::because(__('This endpoint does not hear that event.'), 'event_not_subscribed');
        }

        $eventId = 'evt_'.Str::uuid7()->toString();
        $data = $event === WebhookEvent::NightAuditCompleted
            ? ['night_audit' => ['id' => 0, 'business_date' => now()->toDateString(), 'status' => 'completed', 'trigger' => 'manual', 'forced' => false]]
            : ['submission_id' => 0, 'scope' => 'test', 'type' => '01', 'status' => match ($event) {
                WebhookEvent::EInvoiceRejected => 'invalid',
                WebhookEvent::EInvoiceCancelled => 'cancelled',
                default => 'valid',
            }, 'document_number' => 'TEST-0001', 'lhdn_uuid' => null, 'total_amount' => '100.00', 'currency' => 'MYR'];

        $delivery = DB::transaction(fn (): WebhookDelivery => WebhookDelivery::query()->create([
            'property_id' => $property?->id,
            'webhook_endpoint_id' => $endpoint->id,
            'event' => $event,
            'event_id' => $eventId,
            'payload' => $this->payloads->build($event, $eventId, $property, $data, true),
            'is_test' => true,
            'status' => WebhookDeliveryStatus::Pending,
            'attempts' => 0,
        ]));

        DeliverWebhookDelivery::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }
}
