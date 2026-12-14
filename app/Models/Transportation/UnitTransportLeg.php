<?php

declare(strict_types=1);

namespace App\Models\Transportation;

use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use Carbon\CarbonImmutable;
use Database\Factories\Transportation\UnitTransportLegFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One room travelling one way in one mode. A road transfer may have up to five parts. The date is the unit's arrival
 * date (In) or departure date (Out), so a date change moves the leg with the stay.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property TransportMode $mode
 * @property TransportDirection $direction
 * @property int $part
 * @property TransportChargeType $charge_type
 * @property int|null $transport_route_id
 * @property int|null $transport_departure_id
 * @property int|null $transport_run_id Null on a scheduled leg means the main sailing, implicit if no run exists.
 * @property string|null $pickup_time Road legs only, HH:MM:SS.
 * @property string|null $flight_number
 * @property int|null $bags
 * @property string|null $note
 * @property string|null $handover_note
 * @property CarbonImmutable|null $ticked_at
 * @property int|null $ticked_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'mode', 'direction', 'part', 'charge_type', 'transport_route_id', 'transport_departure_id', 'transport_run_id',
    'pickup_time', 'flight_number', 'bags', 'note', 'handover_note',
])]
final class UnitTransportLeg extends Model
{
    /** @use HasFactory<UnitTransportLegFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'direction' => TransportDirection::class,
            'part' => 'integer',
            'charge_type' => TransportChargeType::class,
            'bags' => 'integer',
            'ticked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class, 'reservation_unit_id');
    }

    /**
     * @return BelongsTo<TransportRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'transport_route_id')->withTrashed();
    }

    /** @return BelongsTo<TransportDeparture, $this> */
    public function departure(): BelongsTo
    {
        return $this->belongsTo(TransportDeparture::class, 'transport_departure_id');
    }

    /** @return BelongsTo<TransportRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TransportRun::class, 'transport_run_id');
    }

    /**
     * The add-on rows this leg's charge created.
     *
     * @return BelongsToMany<UnitAddOn, $this>
     */
    public function addOns(): BelongsToMany
    {
        return $this->belongsToMany(UnitAddOn::class, 'unit_transport_leg_add_ons', 'unit_transport_leg_id', 'unit_add_on_id')->withTimestamps();
    }
}
