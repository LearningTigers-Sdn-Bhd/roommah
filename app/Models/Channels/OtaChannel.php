<?php

declare(strict_types=1);

namespace App\Models\Channels;

use Carbon\CarbonImmutable;
use Database\Factories\Channels\OtaChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One OTA a property can sell on: Agoda, Booking.com and so on. The Channex adapter code is what connects it.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $channex_code
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $is_other
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['code', 'name', 'channex_code', 'sort_order', 'is_active', 'is_other'])]
final class OtaChannel extends Model
{
    /** @use HasFactory<OtaChannelFactory> */
    use HasFactory;

    /**
     * The channel an OTA that is not in the list books through.
     */
    public static function other(): self
    {
        return self::query()->where('is_other', true)->firstOrFail();
    }

    /**
     * The OTA with this name, ignoring case, or the Other row. The revision names the OTA, not its code.
     */
    public static function forName(string $name): self
    {
        $channel = self::query()
            ->where('is_other', false)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->first();

        return $channel ?? self::other();
    }

    /**
     * @param  Builder<OtaChannel>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<OtaChannel>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Whether Roommah can connect this OTA through the channel manager by itself.
     */
    public function isConnectable(): bool
    {
        return $this->is_active && ! $this->is_other && filled($this->channex_code) && $this->code !== 'airbnb';
    }

    /**
     * Whether Channex supports importing pre-existing future bookings for this OTA.
     */
    public function canImportFutureBookings(): bool
    {
        return in_array($this->channex_code, ['BookingCom', 'Expedia'], true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_other' => 'boolean',
        ];
    }
}
