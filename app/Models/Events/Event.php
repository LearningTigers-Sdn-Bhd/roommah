<?php

declare(strict_types=1);

namespace App\Models\Events;

use App\Enums\Events\EventStatus;
use App\Models\Companies\Company;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Events\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A bill for people who are not staying: a wedding dinner, a meeting. One folio, one payer (guest or company).
 * It is never a point-of-sale bill: it only holds facility bookings and manual charges.
 *
 * @property int $id
 * @property int $property_id
 * @property string $number
 * @property string $name
 * @property int|null $payer_guest_id
 * @property int|null $payer_company_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property EventStatus $status
 * @property string|null $notes
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 */
#[Fillable(['number', 'name', 'payer_guest_id', 'payer_company_id', 'starts_on', 'ends_on', 'status', 'notes', 'cancelled_at', 'cancelled_by'])]
final class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => EventStatus::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Guest, $this> */
    public function payerGuest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'payer_guest_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function payerCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'payer_company_id');
    }

    /** @return HasOne<Folio, $this> */
    public function folio(): HasOne
    {
        return $this->hasOne(Folio::class)->where('type', 'event')->where('status', '!=', 'voided');
    }

    /** @return HasMany<Folio, $this> */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class);
    }

    /** @return HasMany<FacilityBooking, $this> */
    public function facilityBookings(): HasMany
    {
        return $this->hasMany(FacilityBooking::class);
    }
}
