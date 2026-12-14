<?php

declare(strict_types=1);

namespace App\Models\Facilities;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Facilities\FacilityGuideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A guide picked for an activity session on the Activities run sheet.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property string|null $phone
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['name', 'phone', 'active'])]
final class FacilityGuide extends Model
{
    /** @use HasFactory<FacilityGuideFactory> */
    use HasFactory, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
