<?php

declare(strict_types=1);

namespace App\Models\Rates;

use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use Database\Factories\Rates\RatePlanActivityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An activity a package suggests on one day of the stay. It pre-fills the booking, and nothing books until it is saved.
 *
 * @property int $id
 * @property int $property_id
 * @property int $rate_plan_id
 * @property int $facility_id
 * @property int|null $facility_session_id
 * @property int $day_offset
 * @property bool $is_default_selected
 * @property int $position
 */
#[Fillable(['facility_id', 'facility_session_id', 'day_offset', 'is_default_selected', 'position'])]
final class RatePlanActivity extends Model
{
    /** @use HasFactory<RatePlanActivityFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['day_offset' => 'integer', 'is_default_selected' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<RatePlan, $this> */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    /** @return BelongsTo<Facility, $this> */
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    /** @return BelongsTo<FacilitySession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(FacilitySession::class, 'facility_session_id');
    }
}
