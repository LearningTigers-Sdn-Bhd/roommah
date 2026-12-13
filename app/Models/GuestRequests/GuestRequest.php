<?php

declare(strict_types=1);

namespace App\Models\GuestRequests;

use App\Enums\GuestRequests\GuestRequestSource;
use App\Enums\GuestRequests\GuestRequestStatus;
use App\Enums\GuestRequests\GuestRequestType;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\GuestRequests\GuestRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A guest service request or complaint tracked by the property.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_unit_id
 * @property int|null $room_id
 * @property GuestRequestType $type
 * @property GuestRequestSource $source
 * @property string $details
 * @property GuestRequestStatus $status
 * @property int|null $assigned_to
 * @property CarbonImmutable|null $assigned_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable $opened_business_date
 * @property int|null $opened_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $resolved_business_date
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $resolution_note
 * @property string|null $external_reference
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read ReservationUnit|null $reservationUnit
 * @property-read Room|null $room
 * @property-read User|null $assignee
 * @property-read User|null $opener
 * @property-read User|null $resolver
 */
#[Fillable(['type', 'source', 'details', 'external_reference'])]
final class GuestRequest extends Model
{
    /** @use HasFactory<GuestRequestFactory> */
    use HasFactory;

    public function elapsedSeconds(?CarbonImmutable $asOf = null): int
    {
        $end = $this->resolved_at ?? $this->cancelled_at ?? $asOf ?? now();

        return max(0, (int) $this->opened_at->diffInSeconds($end, false));
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'reservation_unit_id' => 'integer',
            'room_id' => 'integer',
            'type' => GuestRequestType::class,
            'source' => GuestRequestSource::class,
            'status' => GuestRequestStatus::class,
            'assigned_to' => 'integer',
            'assigned_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'opened_business_date' => 'immutable_date',
            'opened_by' => 'integer',
            'resolved_at' => 'immutable_datetime',
            'resolved_business_date' => 'immutable_date',
            'resolved_by' => 'integer',
            'cancelled_at' => 'immutable_datetime',
            'cancelled_by' => 'integer',
        ];
    }
}
