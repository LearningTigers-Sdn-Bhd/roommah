<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Catalogues\Discount;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Folio\Contracts\BillableReservation;
use App\Services\Folio\Contracts\BillableUnit;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\ReservationUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One sellable room or bed in a reservation, with its own dates, plan, occupants and status.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $property_id
 * @property int $room_type_id
 * @property int|null $whole_room_id
 * @property int $rate_plan_id
 * @property CarbonImmutable $arrival_date
 * @property CarbonImmutable $departure_date
 * @property string $arrival_time
 * @property string $departure_time
 * @property int $adults
 * @property int $children
 * @property UnitStatus $status
 * @property StayType $stay_type
 * @property int|null $discount_id
 * @property bool $late_arrival_expected
 * @property bool $over_capacity
 * @property CarbonImmutable|null $checked_in_at
 * @property CarbonImmutable|null $checked_out_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'room_type_id', 'whole_room_id', 'rate_plan_id', 'arrival_date', 'departure_date',
    'arrival_time', 'departure_time', 'adults', 'children', 'discount_id', 'late_arrival_expected',
])]
final class ReservationUnit extends Model implements BillableUnit
{
    /** @use HasFactory<ReservationUnitFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'arrival_date' => 'date',
            'departure_date' => 'date',
            'adults' => 'integer',
            'children' => 'integer',
            'status' => UnitStatus::class,
            'stay_type' => StayType::class,
            'late_arrival_expected' => 'boolean',
            'over_capacity' => 'boolean',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function wholeRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'whole_room_id');
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /**
     * @return BelongsTo<Discount, $this>
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * @return HasMany<UnitNight, $this>
     */
    public function nights(): HasMany
    {
        return $this->hasMany(UnitNight::class);
    }

    /**
     * @return HasOne<UnitDayUse, $this>
     */
    public function dayUse(): HasOne
    {
        return $this->hasOne(UnitDayUse::class);
    }

    /**
     * @return HasMany<UnitGuest, $this>
     */
    public function guests(): HasMany
    {
        return $this->hasMany(UnitGuest::class);
    }

    /**
     * @return HasMany<ReservationUnitChild, $this>
     */
    public function childAges(): HasMany
    {
        return $this->hasMany(ReservationUnitChild::class);
    }

    /**
     * @return HasMany<UnitAddOn, $this>
     */
    public function addOns(): HasMany
    {
        return $this->hasMany(UnitAddOn::class);
    }

    /**
     * @return HasMany<ReservationUnitTaxWaiver, $this>
     */
    public function taxWaivers(): HasMany
    {
        return $this->hasMany(ReservationUnitTaxWaiver::class);
    }

    /**
     * @return HasMany<Folio, $this>
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class);
    }

    public function unitId(): int
    {
        return $this->id;
    }

    public function unitPropertyId(): int
    {
        return $this->property_id;
    }

    public function unitReservationId(): int
    {
        return $this->reservation_id;
    }

    public function unitProperty(): Property
    {
        /** @var Property $property */
        $property = $this->loadMissing('property.settings')->property;

        return $property;
    }

    public function unitReservation(): BillableReservation
    {
        /** @var Reservation $reservation */
        $reservation = $this->loadMissing('reservation.property.settings')->reservation;

        return $reservation;
    }

    public function unitDiscount(): ?Discount
    {
        return $this->discount_id === null ? null : $this->loadMissing('discount')->discount;
    }

    public function unitIsCheckedIn(): bool
    {
        return $this->status === UnitStatus::CheckedIn;
    }

    public function unitIsCheckedOut(): bool
    {
        return $this->status === UnitStatus::CheckedOut;
    }

    public function unitIsBed(): bool
    {
        return $this->loadMissing('roomType')->roomType->sell_unit === SellUnit::Bed;
    }

    public function unitGuestCount(): int
    {
        return $this->adults + $this->children;
    }

    public function asModel(): Model
    {
        return $this;
    }
}
