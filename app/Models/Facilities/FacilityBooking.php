<?php

declare(strict_types=1);

namespace App\Models\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Facilities\FacilityRateBasis;
use App\Models\Events\Event;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Facilities\FacilityBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Price snapshot: booked_by and rate_basis retain their values at booking, even if settings change.
 * A tour's unit_amount is its whole-party price; a null amount is not posted automatically.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_id
 * @property int|null $event_id
 * @property int|null $reservation_unit_id
 * @property int $facility_id
 * @property int $folio_id
 * @property int|null $tour_rate_plan_id
 * @property CarbonImmutable $booking_date
 * @property string $starts_at
 * @property string $ends_at
 * @property int $quantity
 * @property int $children
 * @property bool $private
 * @property bool $included_in_package
 * @property string|null $unit_amount
 * @property FacilityBookedBy $booked_by
 * @property FacilityRateBasis $rate_basis
 * @property FacilityBookingStatus $status
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 */
#[Fillable(['folio_id', 'booking_date', 'starts_at', 'ends_at', 'quantity', 'children', 'private', 'unit_amount', 'status', 'notes', 'cancelled_at', 'cancelled_by'])]
final class FacilityBooking extends Model
{
    /** @use HasFactory<FacilityBookingFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'booking_date' => 'immutable_date',
            'quantity' => 'integer',
            'children' => 'integer',
            'private' => 'boolean',
            'included_in_package' => 'boolean',
            'unit_amount' => 'decimal:2',
            'booked_by' => FacilityBookedBy::class,
            'rate_basis' => FacilityRateBasis::class,
            'status' => FacilityBookingStatus::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<FacilityBooking> $query */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', [FacilityBookingStatus::Tentative, FacilityBookingStatus::Confirmed]);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<ReservationUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class, 'reservation_unit_id');
    }

    /** @return BelongsTo<Folio, $this> */
    public function folio(): BelongsTo
    {
        return $this->belongsTo(Folio::class);
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function tourRatePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<FacilityBookingChild, $this> */
    public function childAges(): HasMany
    {
        return $this->hasMany(FacilityBookingChild::class);
    }
}
