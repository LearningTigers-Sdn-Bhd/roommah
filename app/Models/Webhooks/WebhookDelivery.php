<?php

declare(strict_types=1);

namespace App\Models\Webhooks;

use App\Enums\Webhooks\WebhookDeliveryStatus;
use App\Enums\Webhooks\WebhookEvent;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $property_id
 * @property int $webhook_endpoint_id
 * @property WebhookEvent $event
 * @property string $event_id
 * @property array<string, mixed> $payload
 * @property bool $is_test
 * @property WebhookDeliveryStatus $status
 * @property int $attempts
 * @property int|null $response_status
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $delivered_at
 * @property-read Property|null $property
 */
#[Fillable(['property_id', 'webhook_endpoint_id', 'event', 'event_id', 'payload', 'is_test', 'status', 'attempts', 'response_status', 'error', 'next_attempt_at', 'delivered_at'])]
final class WebhookDelivery extends Model
{
    /** @return BelongsTo<WebhookEndpoint, $this> */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id')->withTrashed();
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<WebhookDeliveryAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(WebhookDeliveryAttempt::class, 'webhook_delivery_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event' => WebhookEvent::class,
            'payload' => 'array',
            'is_test' => 'boolean',
            'status' => WebhookDeliveryStatus::class,
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }
}
