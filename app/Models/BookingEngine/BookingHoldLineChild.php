<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One child on a hold line, as in `reservation_unit_children`.
 *
 * @property int $id
 * @property int $booking_hold_line_id
 * @property int $age
 */
#[Fillable(['age'])]
final class BookingHoldLineChild extends Model
{
    public $timestamps = false;

    protected $table = 'booking_hold_line_children';

    /**
     * @return BelongsTo<BookingHoldLine, $this>
     */
    public function line(): BelongsTo
    {
        return $this->belongsTo(BookingHoldLine::class, 'booking_hold_line_id');
    }
}
