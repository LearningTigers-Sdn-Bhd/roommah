<?php

declare(strict_types=1);

namespace App\Models\Registration;

use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardField;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Registration\RegistrationCardFieldSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one registration card field behaves for a property.
 *
 * @property int $id
 * @property int $property_id
 * @property RegistrationCardField $field
 * @property FieldVisibility $visibility
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable(['field', 'visibility', 'position'])]
final class RegistrationCardFieldSetting extends Model
{
    /** @use HasFactory<RegistrationCardFieldSettingFactory> */
    use HasFactory;

    protected $table = 'registration_card_fields';

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @param  Builder<RegistrationCardFieldSetting>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'field' => RegistrationCardField::class,
            'visibility' => FieldVisibility::class,
            'position' => 'integer',
        ];
    }
}
