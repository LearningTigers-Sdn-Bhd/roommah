<?php

declare(strict_types=1);

namespace App\Jobs\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Integrations\Webhooks\WebhookResponse;
use App\Integrations\Webhooks\WebhookTransport;
use App\Models\Webhooks\WebhookDelivery;
use App\Models\Webhooks\WebhookEndpoint;
use App\Services\Webhooks\WebhookSigner;
use App\Services\Webhooks\WebhookUrlGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * One try at one delivery. Each try re-checks the address (SEC-08) and signs with the endpoint's current secret.
 * Safe to run twice: a delivery that is final, or not due yet, is left alone.
 */
final class DeliverWebhookDelivery implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const int MAX_TRIES = 5;

    /** Seconds to wait after try 1, 2, 3 and 4. */
    private const array BACKOFF_SECONDS = [60, 300, 900, 3600];

    /** An endpoint with no success for this long is turned off by the system. */
    private const int DISABLE_AFTER_DAYS = 3;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(WebhookUrlGuard $guard, WebhookTransport $transport, WebhookSigner $signer): void
    {
        $delivery = $this->claim();
        if ($delivery === null) {
            return;
        }

        $endpoint = $delivery->endpoint;
        if ($endpoint === null || ! $endpoint->is_active) {
            $this->finish($delivery, WebhookDeliveryStatus::Failed, null, 'endpoint_off');

            return;
        }

        try {
            $address = $guard->pinnedAddress($endpoint->url);
        } catch (RuntimeException) {
            $this->record($delivery, new WebhookResponse(null, 'address_not_allowed', 0));
            $this->finish($delivery->refresh(), WebhookDeliveryStatus::Failed, null, 'address_not_allowed');
            $this->markFailing($endpoint);

            return;
        }

        $body = json_encode($delivery->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $headers = $signer->headers((string) $endpoint->secret, $body, $delivery->event->value, $delivery->event_id, now()->getTimestamp());
        $answer = $transport->post($endpoint->url, $address, $body, $headers);

        $this->record($delivery, $answer);
        $attempts = $delivery->attempts; // record() has already counted this try.

        if ($answer->succeeded()) {
            $this->finish($delivery->refresh(), WebhookDeliveryStatus::Delivered, $answer, null);
            $endpoint->update(['failing_since' => null]);

            return;
        }

        if ($answer->refused()) {
            $this->finish($delivery->refresh(), WebhookDeliveryStatus::Refused, $answer, $answer->error);
            $this->markFailing($endpoint);

            return;
        }

        if ($attempts >= self::MAX_TRIES) {
            $this->finish($delivery->refresh(), WebhookDeliveryStatus::Failed, $answer, $answer->error);
            $this->markFailing($endpoint);

            return;
        }

        $delay = self::BACKOFF_SECONDS[$attempts - 1];
        $delivery->update(['status' => WebhookDeliveryStatus::Retrying, 'next_attempt_at' => now()->addSeconds($delay)]);
        $this->markFailing($endpoint);
        self::dispatch($delivery->id)->delay(now()->addSeconds($delay));
    }

    /**
     * Locks the row and returns it only when a try is due. A final delivery, or one not due yet, returns null.
     */
    private function claim(): ?WebhookDelivery
    {
        return DB::transaction(function (): ?WebhookDelivery {
            $delivery = WebhookDelivery::query()->with('endpoint')->whereKey($this->deliveryId)->lockForUpdate()->first();
            if ($delivery === null || $delivery->status->isFinal()) {
                return null;
            }
            if ($delivery->next_attempt_at !== null && $delivery->next_attempt_at->isFuture()) {
                return null;
            }

            return $delivery;
        });
    }

    private function record(WebhookDelivery $delivery, WebhookResponse $answer): void
    {
        DB::table('webhook_delivery_attempts')->insert([
            'webhook_delivery_id' => $delivery->id,
            'attempt' => $delivery->attempts + 1,
            'response_status' => $answer->status,
            'error' => $answer->error,
            'duration_ms' => $answer->durationMs,
            'attempted_at' => now(),
        ]);

        $delivery->update([
            'attempts' => $delivery->attempts + 1,
            'response_status' => $answer->status,
            'error' => $answer->error,
        ]);
    }

    private function finish(WebhookDelivery $delivery, WebhookDeliveryStatus $status, ?WebhookResponse $answer, ?string $error): void
    {
        $delivery->update([
            'status' => $status,
            'next_attempt_at' => null,
            'delivered_at' => $status === WebhookDeliveryStatus::Delivered ? now() : $delivery->delivered_at,
            'response_status' => $answer !== null ? $answer->status : $delivery->response_status,
            'error' => $error,
        ]);
    }

    /** Starts the clock on an endpoint that has no success, and turns it off after three days. */
    private function markFailing(WebhookEndpoint $endpoint): void
    {
        $since = $endpoint->failing_since ?? now();
        $endpoint->update(['failing_since' => $since]);

        if ($since->lt(now()->subDays(self::DISABLE_AFTER_DAYS))) {
            $endpoint->update([
                'is_active' => false,
                'disabled_at' => now(),
                'disabled_reason' => 'No successful delivery for '.self::DISABLE_AFTER_DAYS.' days',
            ]);
        }
    }
}
