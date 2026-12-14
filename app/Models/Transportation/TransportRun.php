<?php

declare(strict_types=1);

namespace App\Models\Transportation;

use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Transportation\TransportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A dated vehicle run. The lowest-id run for a departure and date is its main sailing; null times inherit the timetable.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property CarbonImmutable $date
 * @property RunKind $kind
 * @property TransportDirection|null $direction
 * @property int|null $transport_departure_id
 * @property string|null $leaves_at
 * @property string|null $arrives_at
 * @property string|null $pickup_point
 * @property int|null $vehicle_id
 * @property RunJobType|null $job_type
 * @property string|null $note
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['mode', 'date', 'kind', 'direction', 'transport_departure_id', 'leaves_at', 'arrives_at', 'pickup_point', 'vehicle_id', 'job_type', 'note', 'cancelled_at', 'cancelled_by', 'done_at', 'done_by'])]
final class TransportRun extends Model
{
    /** @use HasFactory<TransportRunFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'date' => 'immutable_date',
            'kind' => RunKind::class,
            'direction' => TransportDirection::class,
            'job_type' => RunJobType::class,
            'cancelled_at' => 'immutable_datetime',
            'done_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<TransportDeparture, $this> */
    public function departure(): BelongsTo
    {
        return $this->belongsTo(TransportDeparture::class, 'transport_departure_id');
    }

    /** @return BelongsTo<TransportVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class);
    }

    /** @return BelongsToMany<TransportCrewMember, $this> */
    public function crew(): BelongsToMany
    {
        return $this->belongsToMany(TransportCrewMember::class, 'transport_run_crew', 'transport_run_id', 'transport_crew_id')
            ->withTrashed()
            ->withPivot('in_charge')
            ->withTimestamps()
            ->orderByPivot('in_charge', 'desc')
            ->orderBy('transport_crew.name');
    }
}
