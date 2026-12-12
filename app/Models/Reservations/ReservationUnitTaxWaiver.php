<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\TaxWaiverReason;
use App\Models\Catalogues\Tax;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\Reservations\ReservationUnitTaxWaiverFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax waived for one reservation unit because it was collected elsewhere or the guest has a receipt.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property int $tax_id
 * @property TaxWaiverReason $reason
 * @property string|null $paid_to
 * @property string $reference
 * @property int $user_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['tax_id', 'reason', 'paid_to', 'reference'])]
final class ReservationUnitTaxWaiver extends Model
{
    /** @use HasFactory<ReservationUnitTaxWaiverFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason' => TaxWaiverReason::class,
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
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }

    /**
     * @return BelongsTo<Tax, $this>
     */
    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
