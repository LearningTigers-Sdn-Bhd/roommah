<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Models\Property\Property;
use Database\Factories\BookingEngine\PropertyFaqFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A question a property answers on its booking website.
 *
 * @property int $id
 * @property int $property_id
 * @property string|null $topic
 * @property string $question
 * @property string $answer
 * @property int $position
 * @property bool $active
 */
#[Fillable(['topic', 'question', 'answer', 'position', 'active'])]
final class PropertyFaq extends Model
{
    /** @use HasFactory<PropertyFaqFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
