<?php

declare(strict_types=1);

namespace App\Models\Webhooks;

use App\Enums\Webhooks\WebhookEvent;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The secret is encrypted and hidden. It is shown once, when it is made or rotated.
 *
 * @property int $id
 * @property int|null $property_id
 * @property string $name
 * @property string $url
 * @property string $secret
 * @property bool $is_active
 * @property CarbonImmutable|null $failing_since
 * @property CarbonImmutable|null $disabled_at
 * @property string|null $disabled_reason
 * @property-read Property|null $property
 */
#[Fillable(['property_id', 'name', 'url', 'secret', 'is_active', 'failing_since', 'disabled_at', 'disabled_reason'])]
#[Hidden(['secret'])]
final class WebhookEndpoint extends Model
{
    use SoftDeletes;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /** @return array<int, string> The event values this endpoint hears. */
    public function subscribedEvents(): array
    {
        return $this->getConnection()->table('webhook_endpoint_events')
            ->where('webhook_endpoint_id', $this->id)->orderBy('event')->pluck('event')
            ->map(fn (string $event): string => WebhookEvent::from($event)->value)->all();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'failing_since' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
        ];
    }
}
