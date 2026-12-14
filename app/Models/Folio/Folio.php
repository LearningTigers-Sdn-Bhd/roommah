<?php

declare(strict_types=1);

namespace App\Models\Folio;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Models\Companies\Company;
use App\Models\Events\Event;
use App\Models\Guests\Guest;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Folio\FolioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The bill for a reservation, one of its units, a third-party payer, or an event.
 * Balance is always calculated from folio_lines, never stored.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_id
 * @property int|null $event_id
 * @property int|null $reservation_unit_id
 * @property string $number
 * @property FolioType $type
 * @property FolioStatus $status
 * @property int|null $payer_guest_id
 * @property int|null $payer_company_id
 * @property string|null $invoice_number
 * @property string|null $legacy_number
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'reservation_id', 'event_id', 'reservation_unit_id', 'number', 'type', 'status',
    'payer_guest_id', 'payer_company_id', 'invoice_number', 'legacy_number', 'closed_at', 'closed_by',
])]
final class Folio extends Model
{
    /** @use HasFactory<FolioFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FolioType::class,
            'status' => FolioStatus::class,
            'closed_at' => 'datetime',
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
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** The record an activity about this folio belongs to: its reservation, or its event. */
    public function auditSubject(): Model
    {
        $this->loadMissing(['reservation', 'event']);

        return $this->reservation ?? $this->event ?? $this;
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function payerGuest(): BelongsTo
    {
        return $this->belongsTo(Guest::class, 'payer_guest_id');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function payerCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'payer_company_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<FolioLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(FolioLine::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<FolioInvoiceIssue, $this>
     */
    public function invoiceIssues(): HasMany
    {
        return $this->hasMany(FolioInvoiceIssue::class);
    }
}
