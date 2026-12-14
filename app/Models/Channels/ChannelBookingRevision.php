<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\RevisionKind;
use App\Models\Reservations\Reservation;
use Carbon\CarbonImmutable;
use Database\Factories\Channels\ChannelBookingRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One booking revision as Channex sent it. A duplicate `revision_id` is ignored by the unique index. `processed_at`
 * means the reservation is saved; `acknowledged_at` means Channex took the acknowledgement. A revision older than one
 * already applied for the same booking is marked `superseded` and changes nothing.
 *
 * @property int $id
 * @property int $channel_property_id
 * @property int|null $channel_connection_id
 * @property string $external_booking_id
 * @property string $revision_id
 * @property RevisionKind $kind
 * @property CarbonImmutable|null $inserted_at
 * @property array<string, mixed> $payload
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable|null $acknowledged_at
 * @property bool $superseded
 * @property int|null $reservation_id
 * @property string|null $error
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['channel_property_id', 'channel_connection_id', 'external_booking_id', 'revision_id', 'kind', 'inserted_at', 'payload', 'processed_at', 'acknowledged_at', 'superseded', 'reservation_id', 'error'])]
final class ChannelBookingRevision extends Model
{
    /** @use HasFactory<ChannelBookingRevisionFactory> */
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
     * @return BelongsTo<ChannelConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class, 'channel_connection_id');
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @param  Builder<ChannelBookingRevision>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('processed_at')->where('superseded', false);
    }

    /**
     * @param  Builder<ChannelBookingRevision>  $query
     */
    public function scopeAwaitingAcknowledgement(Builder $query): void
    {
        $query->whereNotNull('processed_at')->whereNull('acknowledged_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RevisionKind::class,
            'inserted_at' => 'immutable_datetime',
            'payload' => 'array',
            'processed_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'superseded' => 'boolean',
        ];
    }
}
