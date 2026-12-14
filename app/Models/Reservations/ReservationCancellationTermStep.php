<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One "N or more days before arrival -> charge" step of a saved cancellation term.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_cancellation_term_id
 * @property int $days_before
 * @property string|null $amount
 * @property string|null $percent
 */
#[Fillable(['property_id', 'days_before', 'amount', 'percent'])]
final class ReservationCancellationTermStep extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days_before' => 'integer', 'amount' => 'decimal:2', 'percent' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<ReservationCancellationTerm, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(ReservationCancellationTerm::class, 'reservation_cancellation_term_id');
    }
}
