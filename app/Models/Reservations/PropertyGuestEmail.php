<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\GuestEmailKey;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property GuestEmailKey $email
 * @property string $subject
 * @property string $body
 */
#[Fillable(['email', 'subject', 'body'])]
final class PropertyGuestEmail extends Model
{
    protected function casts(): array
    {
        return [
            'email' => GuestEmailKey::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
