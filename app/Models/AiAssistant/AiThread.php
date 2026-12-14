<?php

declare(strict_types=1);

namespace App\Models\AiAssistant;

use App\Enums\AiAssistant\AiPlace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $property_id
 * @property int|null $reservation_unit_id
 * @property AiPlace $place
 * @property CarbonImmutable|null $escalated_at
 * @property CarbonImmutable|null $resolved_at
 */
#[Fillable(['property_id', 'reservation_unit_id', 'place', 'owner_hash', 'escalated_at', 'resolved_at'])]
#[Hidden(['owner_hash'])]
final class AiThread extends Model
{
    use HasUuids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['place' => AiPlace::class, 'escalated_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
