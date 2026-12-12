<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $reservation_id
 * @property string $locale
 * @property string $body
 * @property bool $show_recipient
 * @property bool $show_prices
 * @property bool $show_cancellation_policy
 * @property bool $show_payment_details
 * @property int|null $updated_by
 */
#[Fillable([
    'locale', 'body', 'show_recipient', 'show_prices',
    'show_cancellation_policy', 'show_payment_details',
])]
final class ReservationConfirmationLetter extends Model
{
    protected function casts(): array
    {
        return [
            'show_recipient' => 'boolean',
            'show_prices' => 'boolean',
            'show_cancellation_policy' => 'boolean',
            'show_payment_details' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
