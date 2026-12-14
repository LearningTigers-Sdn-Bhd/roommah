<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelAlertEvent;
use Carbon\CarbonImmutable;
use Database\Factories\Channels\ChannelAlertFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A problem the provider reported or Roommah found, such as a booking that could not be saved or a rate error. The
 * same event for the same revision is kept once while it is open.
 *
 * @property int $id
 * @property int $channel_property_id
 * @property ChannelAlertEvent $event
 * @property string|null $external_booking_id
 * @property string|null $revision_id
 * @property array<string, mixed> $payload
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['channel_property_id', 'event', 'external_booking_id', 'revision_id', 'payload', 'resolved_at'])]
final class ChannelAlert extends Model
{
    /** @use HasFactory<ChannelAlertFactory> */
    use HasFactory;

    public const ?string UPDATED_AT = null;

    /**
     * @return BelongsTo<ChannelProperty, $this>
     */
    public function channelProperty(): BelongsTo
    {
        return $this->belongsTo(ChannelProperty::class);
    }

    /**
     * @param  Builder<ChannelAlert>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => ChannelAlertEvent::class,
            'payload' => 'array',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
