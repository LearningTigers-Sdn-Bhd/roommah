<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Folio\FolioStatus;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\ReservationStatus;
use App\Models\BookingEngine\BookingHold;
use App\Models\CityLedger\PaymentProof;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioRoutingRule;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Folio\Contracts\BillableReservation;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One booking of a property containing one or more reservation units (a room or a bed each).
 *
 * @property int $id
 * @property int $property_id
 * @property string $reference
 * @property string $short_code
 * @property ReservationStatus $status
 * @property int $booker_guest_id
 * @property int|null $company_id
 * @property string|null $group_name
 * @property BillingMode $billing_mode
 * @property CollectedTaxesPayer|null $collected_taxes_payer
 * @property int $booking_source_id
 * @property int|null $sales_person_id
 * @property int|null $market_segment_id
 * @property string|null $external_reference
 * @property string|null $notes
 * @property int|null $created_by
 * @property int|null $deposit_percent
 * @property CarbonImmutable|null $deposit_due_at
 * @property CarbonImmutable|null $full_payment_due_at
 * @property CarbonImmutable|null $cancellation_requested_at
 * @property int|null $cancellation_requested_by
 * @property CarbonImmutable|null $cancellation_resolved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'booker_guest_id', 'company_id', 'group_name', 'billing_mode', 'collected_taxes_payer',
    'booking_source_id', 'sales_person_id', 'market_segment_id', 'external_reference', 'notes',
])]
final class Reservation extends Model implements BillableReservation
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'billing_mode' => BillingMode::class,
            'collected_taxes_payer' => CollectedTaxesPayer::class,
            'deposit_percent' => 'integer',
            'deposit_due_at' => 'immutable_datetime',
            'full_payment_due_at' => 'immutable_datetime',
            'cancellation_requested_at' => 'immutable_datetime',
            'cancellation_resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<BookingSource, $this>
     */
    public function bookingSource(): BelongsTo
    {
        return $this->belongsTo(BookingSource::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function booker(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'booker_guest_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    /**
     * @return BelongsTo<MarketSegment, $this>
     */
    public function marketSegment(): BelongsTo
    {
        return $this->belongsTo(MarketSegment::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancellationRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancellation_requested_by');
    }

    /**
     * @return HasOne<BookingHold, $this>
     */
    public function bookingHold(): HasOne
    {
        return $this->hasOne(BookingHold::class);
    }

    /**
     * @return HasMany<ReservationUnit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(ReservationUnit::class);
    }

    /**
     * @return HasMany<FolioRoutingRule, $this>
     */
    public function routingRules(): HasMany
    {
        return $this->hasMany(FolioRoutingRule::class);
    }

    /**
     * @return HasMany<Folio, $this>
     */
    public function folios(): HasMany
    {
        return $this->hasMany(Folio::class);
    }

    /**
     * @return HasMany<ReservationRemark, $this>
     */
    public function remarks(): HasMany
    {
        return $this->hasMany(ReservationRemark::class);
    }

    public function reservationId(): int
    {
        return $this->id;
    }

    public function reservationPropertyId(): int
    {
        return $this->property_id;
    }

    public function reservationProperty(): Property
    {
        /** @var Property $property */
        $property = $this->loadMissing('property.settings')->property;

        return $property;
    }

    public function reservationBookerGuestId(): int
    {
        return $this->booker_guest_id;
    }

    public function reservationCompanyId(): ?int
    {
        return $this->company_id;
    }

    public function reservationCollectedTaxesPayer(): ?string
    {
        return $this->collected_taxes_payer?->value;
    }

    public function reservationCreatedAt(): ?CarbonImmutable
    {
        return $this->created_at;
    }

    public function asModel(): Model
    {
        return $this;
    }

    /**
     * Bookings whose agent payments are still followed up. A completed stay counts while the company folio is open,
     * because guests can leave before the agent has paid.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function agentPaymentsOpen(Builder $query): void
    {
        $query->whereNotNull('deposit_due_at')->where(static fn (Builder $bookings) => $bookings
            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::InHouse->value])
            ->orWhere(static fn (Builder $ended) => $ended
                ->where('status', ReservationStatus::Completed->value)
                ->whereHas('folios', static fn (Builder $folios) => $folios->where('status', FolioStatus::Open->value)->whereNotNull('payer_company_id'))));
    }

    /**
     * @return HasMany<PaymentProof, $this>
     */
    public function paymentProofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }
}
