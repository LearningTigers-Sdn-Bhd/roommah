<?php

declare(strict_types=1);

namespace App\Models\Facilities;

use Database\Factories\Facilities\FacilityBookingChildFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One child's age on a tour or package activity. Scope through the parent booking.
 *
 * @property int $id
 * @property int $facility_booking_id
 * @property int $age
 */
#[Fillable(['age'])]
final class FacilityBookingChild extends Model
{
    /** @use HasFactory<FacilityBookingChildFactory> */
    use HasFactory;

    /** @return BelongsTo<FacilityBooking, $this> */
    public function facilityBooking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class);
    }
}
