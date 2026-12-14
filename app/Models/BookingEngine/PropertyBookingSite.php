<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\Payments\PaymentMode;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\PropertyBookingSiteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * The booking website of a property: its mode, payment mode, template and saved design. Images are media on this row,
 * with the template's slot key as a custom property.
 *
 * @property int $id
 * @property int $property_id
 * @property BookingEngineMode $mode
 * @property PaymentMode $payment_mode
 * @property int|null $site_template_id
 * @property string|null $main_color
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['mode', 'payment_mode', 'site_template_id', 'main_color', 'seo_title', 'seo_description', 'published_at'])]
final class PropertyBookingSite extends Model implements HasMedia
{
    /** @use HasFactory<PropertyBookingSiteFactory> */
    use HasFactory, InteractsWithMedia;

    /** The collection holding one image per template slot. */
    public const string IMAGES = 'images';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGES)
            ->useDisk((string) config('media-library.disk_name', 'local'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => BookingEngineMode::class,
            'payment_mode' => PaymentMode::class,
            'published_at' => 'immutable_datetime',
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
     * @return BelongsTo<SiteTemplate, $this>
     */
    public function siteTemplate(): BelongsTo
    {
        return $this->belongsTo(SiteTemplate::class);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}
