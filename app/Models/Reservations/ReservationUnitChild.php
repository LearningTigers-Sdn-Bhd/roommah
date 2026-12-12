<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use Database\Factories\Reservations\ReservationUnitChildFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The age of one child on a reservation unit.
 *
 * @property int $id
 * @property int $reservation_unit_id
 * @property int $age
 */
#[Fillable(['age'])]
final class ReservationUnitChild extends Model
{
    /** @use HasFactory<ReservationUnitChildFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ReservationUnit, $this>
     */
    public function reservationUnit(): BelongsTo
    {
        return $this->belongsTo(ReservationUnit::class);
    }
}
