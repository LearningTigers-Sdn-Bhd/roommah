<?php

declare(strict_types=1);

namespace App\Models\Channels;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property int $ota_channel_id
 * @property string|null $custom_name
 * @property string|null $listing_id
 * @property string|null $username
 * @property string|null $password
 * @property CarbonImmutable|null $processed_at
 * @property int $revision
 * @property-read OtaChannel $channel
 */
#[Fillable(['property_id', 'ota_channel_id', 'custom_name', 'listing_id', 'username', 'password'])]
#[Hidden(['username', 'password'])]
final class PropertyOtaAccount extends Model
{
    /** @return BelongsTo<OtaChannel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(OtaChannel::class, 'ota_channel_id');
    }

    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['username' => 'encrypted', 'password' => 'encrypted', 'processed_at' => 'immutable_datetime', 'revision' => 'integer'];
    }
}
