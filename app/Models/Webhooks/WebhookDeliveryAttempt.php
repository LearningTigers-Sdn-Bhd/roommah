<?php

declare(strict_types=1);

namespace App\Models\Webhooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $webhook_delivery_id
 * @property int $attempt
 * @property int|null $response_status
 * @property int $duration_ms
 * @property CarbonImmutable $attempted_at
 */
#[Fillable(['webhook_delivery_id', 'attempt', 'response_status', 'error', 'duration_ms', 'attempted_at'])]
final class WebhookDeliveryAttempt extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<WebhookDelivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(WebhookDelivery::class, 'webhook_delivery_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['attempted_at' => 'immutable_datetime'];
    }
}
