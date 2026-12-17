<?php

declare(strict_types=1);

namespace App\Actions\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Exceptions\ActionRefused;
use App\Jobs\Webhooks\DeliverWebhookDelivery;
use App\Models\Property\Property;
use App\Models\User;
use App\Models\Webhooks\WebhookDelivery;
use Illuminate\Support\Facades\DB;

/**
 * A new try on the same row, with the same event id and body. Only refused or failed deliveries can be retried.
 */
final class RetryWebhookDelivery
{
    public function __invoke(User $actor, ?Property $property, int $deliveryId): WebhookDelivery
    {
        $delivery = DB::transaction(function () use ($property, $deliveryId): WebhookDelivery {
            $delivery = WebhookDelivery::query()->where('property_id', $property?->id)->whereKey($deliveryId)->lockForUpdate()->firstOrFail();
            if (! in_array($delivery->status, [WebhookDeliveryStatus::Refused, WebhookDeliveryStatus::Failed], true)) {
                throw ActionRefused::because(__('Only refused or failed deliveries can be sent again.'), 'not_retryable');
            }

            $delivery->update(['status' => WebhookDeliveryStatus::Pending, 'attempts' => 0, 'next_attempt_at' => null, 'error' => null]);

            return $delivery;
        });

        DeliverWebhookDelivery::dispatch($delivery->id)->afterCommit();

        return $delivery;
    }
}
