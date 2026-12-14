<?php

declare(strict_types=1);

namespace App\Models\Facilities;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Facilities\FacilitySlotCrewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared by every booking in the same facility slot; keeps past crew names after soft deletion.
 *
 * @property int $id
 * @property int $property_id
 * @property int $facility_id
 * @property CarbonImmutable $slot_date
 * @property string $starts_at
 * @property string $ends_at
 * @property int|null $facility_guide_id
 * @property int|null $facility_boatman_id
 * @property int|null $facility_boat_id
 */
#[Fillable(['slot_date', 'starts_at', 'ends_at', 'facility_guide_id', 'facility_boatman_id', 'facility_boat_id'])]
final class FacilitySlotCrew extends Model
{
    /** @use HasFactory<FacilitySlotCrewFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['slot_date' => 'immutable_date'];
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

    /** @return BelongsTo<FacilityGuide, $this> */
    public function guide(): BelongsTo
    {
        return $this->belongsTo(FacilityGuide::class, 'facility_guide_id')->withTrashed();
    }

    /** @return BelongsTo<FacilityGuide, $this> */
    public function boatman(): BelongsTo
    {
        return $this->belongsTo(FacilityGuide::class, 'facility_boatman_id')->withTrashed();
    }

    /** @return BelongsTo<FacilityBoat, $this> */
    public function boat(): BelongsTo
    {
        return $this->belongsTo(FacilityBoat::class, 'facility_boat_id')->withTrashed();
    }
}
