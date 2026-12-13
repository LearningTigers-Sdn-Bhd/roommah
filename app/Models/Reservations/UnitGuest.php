<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Models\Guests\Guest;
use App\Models\Registration\RegistrationCard;
use Database\Factories\Reservations\UnitGuestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An occupant of a reservation unit. One occupant per unit may be primary.
 *
 * @property int $id
 * @property int $reservation_unit_id
 * @property int $guest_id
 * @property bool $is_primary
 */
#[Fillable(['guest_id', 'is_primary'])]
final class UnitGuest extends Model
{
    /** @use HasFactory<UnitGuestFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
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
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return HasMany<RegistrationCard, $this>
     */
    public function registrationCards(): HasMany
    {
        return $this->hasMany(RegistrationCard::class);
    }
}
