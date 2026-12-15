<?php

declare(strict_types=1);

namespace App\Models\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\NightAudit\NightAuditExceptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $night_audit_id
 * @property AuditStep $step
 * @property int|null $reservation_unit_id
 * @property int|null $add_on_id
 * @property int|null $facility_booking_id
 * @property AuditExceptionType $type
 * @property string $message
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $resolution_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 * @property-read NightAudit $audit
 * @property-read ReservationUnit|null $unit
 * @property-read FacilityBooking|null $facilityBooking
 * @property-read User|null $resolvedBy
 */
#[Fillable([
    'property_id', 'night_audit_id', 'step', 'reservation_unit_id', 'add_on_id', 'facility_booking_id', 'type', 'message',
    'resolved_at', 'resolved_by', 'resolution_reason', 'created_at', 'updated_at',
])]
final class NightAuditException extends Model
{
    /** @use HasFactory<NightAuditExceptionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<NightAudit, $this>
     */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(NightAudit::class, 'night_audit_id');
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class, 'reservation_unit_id');
    }

    /**
     * @return BelongsTo<FacilityBooking, $this>
     */
    public function facilityBooking(): BelongsTo
    {
        return $this->belongsTo(FacilityBooking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'night_audit_id' => 'integer',
            'step' => AuditStep::class,
            'reservation_unit_id' => 'integer',
            'add_on_id' => 'integer',
            'facility_booking_id' => 'integer',
            'type' => AuditExceptionType::class,
            'resolved_at' => 'immutable_datetime',
            'resolved_by' => 'integer',
        ];
    }
}
