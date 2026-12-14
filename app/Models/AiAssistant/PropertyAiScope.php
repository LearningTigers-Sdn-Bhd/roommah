<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use App\Enums\AiAssistant\AiScope;
use App\Models\Property\Property;
use Database\Factories\AiAssistant\PropertyAiScopeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $property_id
 * @property AiScope $scope
 * @property bool $allowed
 * @property bool $enabled
 */
#[Fillable(['scope', 'allowed', 'enabled'])]
final class PropertyAiScope extends Model
{
    /** @use HasFactory<PropertyAiScopeFactory> */
    use HasFactory;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['scope' => AiScope::class, 'allowed' => 'boolean', 'enabled' => 'boolean'];
    }
}
