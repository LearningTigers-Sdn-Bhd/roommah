<?php

declare(strict_types=1);

namespace App\Models\CityLedger;

use App\Models\Reservations\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per payment email sent to an agent, so each is sent once per stage and kind.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int $property_id
 * @property string $stage
 * @property string $kind
 * @property CarbonImmutable $sent_at
 */
#[Fillable(['reservation_id', 'stage', 'kind', 'sent_at'])]
final class AgentPaymentReminder extends Model
{
    public $timestamps = true;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
