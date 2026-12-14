<?php

declare(strict_types=1);

namespace App\Models\SelfCheckIn;

use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property int $reservation_unit_id
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $redeemed_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'token_hash', 'expires_at', 'redeemed_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
final class BookingPreCheckInToken extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'redeemed_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeForStay(Builder $query, ReservationUnit $stay): void
    {
        $query->where('property_id', $stay->property_id)->where('reservation_unit_id', $stay->id);
    }

    /** @param Builder<self> $query */
    public function scopeUnrevoked(Builder $query): void
    {
        $query->whereNull('revoked_at');
    }
}
