<?php

declare(strict_types=1);

namespace App\Models\Reservations;

use App\Enums\Reservations\ConfirmationLetterTitle;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property ConfirmationLetterTitle $title
 * @property string|null $default_body
 */
#[Fillable(['title', 'default_body'])]
final class ConfirmationLetterSetting extends Model
{
    protected function casts(): array
    {
        return [
            'title' => ConfirmationLetterTitle::class,
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
