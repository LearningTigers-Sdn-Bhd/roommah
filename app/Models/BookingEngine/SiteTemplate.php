<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Enums\BookingEngine\SiteTemplateStatus;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\SiteTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A microsite template. A Standard one is shared, a Custom one belongs to one property. Its key matches a template folder
 * in the microsite repository, and its slots are the images that folder can show.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property SiteTemplateType $type
 * @property int|null $property_id
 * @property SiteTemplateStatus $status
 * @property bool $allows_main_color
 * @property string|null $preview_url
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'name', 'type', 'property_id', 'status', 'allows_main_color', 'preview_url'])]
final class SiteTemplate extends Model
{
    /** @use HasFactory<SiteTemplateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SiteTemplateType::class,
            'status' => SiteTemplateStatus::class,
            'allows_main_color' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return HasMany<SiteTemplateSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(SiteTemplateSlot::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', SiteTemplateStatus::Available->value);
    }
}
