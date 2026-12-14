<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use App\Models\Property\Property;
use Database\Factories\AiAssistant\PropertyAiCredentialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property string $openai_key
 * @property int $monthly_cap_micros
 */
#[Fillable(['openai_key', 'monthly_cap_micros'])]
#[Hidden(['openai_key'])]
final class PropertyAiCredential extends Model
{
    /** @use HasFactory<PropertyAiCredentialFactory> */
    use HasFactory;

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['openai_key' => 'encrypted'];
    }
}
