<?php

declare(strict_types=1);

namespace App\Models\Platform;

use App\Models\Property\Property;
use App\Observers\Platform\UseSupportActor;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * @property int|null $property_id
 */
#[ObservedBy([UseSupportActor::class])]
final class Activity extends SpatieActivity
{
    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attribute_changes' => 'collection',
            'properties' => 'collection',
            'property_id' => 'integer',
        ];
    }
}
