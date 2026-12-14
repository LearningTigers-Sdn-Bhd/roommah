<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Models\Rates\RatePlan;
use Carbon\CarbonImmutable;
use Database\Factories\Channels\ChannelConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One OTA connected to a property through the channel manager. `settings` is the adapter payload sent to Channex (hotel
 * id and options). It never holds an OTA password. `unmapped_rate_plan_id` is the rate plan a booking on an OTA rate
 * that is not mapped at the channel manager is saved on; null refuses such bookings.
 *
 * @property int $id
 * @property int $channel_property_id
 * @property int $ota_channel_id
 * @property string|null $external_channel_id
 * @property array<string, mixed> $settings
 * @property int|null $unmapped_rate_plan_id
 * @property ChannelConnectionStatus $status
 * @property CarbonImmutable|null $activated_at
 * @property string|null $last_error
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['channel_property_id', 'ota_channel_id', 'external_channel_id', 'settings', 'unmapped_rate_plan_id', 'status', 'activated_at', 'last_error'])]
final class ChannelConnection extends Model
{
    /** @use HasFactory<ChannelConnectionFactory> */
    use HasFactory;

    /**
     * The adapter setting that names the hotel on the OTA. Channex adapters call it `hotel_id` or `hotel_code`.
     */
    public const array HOTEL_ID_KEYS = ['hotel_id', 'hotel_code'];

    /**
     * The hotel id from the saved settings, or null.
     */
    public function hotelId(): ?string
    {
        return self::hotelIdFrom($this->settings);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function hotelIdFrom(array $settings): ?string
    {
        foreach (self::HOTEL_ID_KEYS as $key) {
            if (filled($settings[$key] ?? null)) {
                return trim((string) $settings[$key]);
            }
        }

        return null;
    }

    /**
     * @return BelongsTo<ChannelProperty, $this>
     */
    public function channelProperty(): BelongsTo
    {
        return $this->belongsTo(ChannelProperty::class);
    }

    /**
     * @return BelongsTo<OtaChannel, $this>
     */
    public function otaChannel(): BelongsTo
    {
        return $this->belongsTo(OtaChannel::class);
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function unmappedRatePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class, 'unmapped_rate_plan_id');
    }

    /**
     * @return HasMany<ChannelOtaMapping, $this>
     */
    public function otaMappings(): HasMany
    {
        return $this->hasMany(ChannelOtaMapping::class);
    }

    /**
     * The rate plan pairs of the channel property, for scoped route binding under a connection.
     *
     * @return HasMany<ChannelRatePlanMapping, $this>
     */
    public function ratePlanMappings(): HasMany
    {
        return $this->hasMany(ChannelRatePlanMapping::class, 'channel_property_id', 'channel_property_id');
    }

    /**
     * The room type mappings of the channel property, for scoped route binding under a connection.
     *
     * @return HasMany<ChannelRoomTypeMapping, $this>
     */
    public function roomTypeMappings(): HasMany
    {
        return $this->hasMany(ChannelRoomTypeMapping::class, 'channel_property_id', 'channel_property_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'status' => ChannelConnectionStatus::class,
            'activated_at' => 'immutable_datetime',
        ];
    }
}
