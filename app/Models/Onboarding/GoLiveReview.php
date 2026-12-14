<?php

declare(strict_types=1);

namespace App\Models\Onboarding;

use App\Enums\Onboarding\GoLiveDecision;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property CarbonImmutable $submitted_at
 * @property GoLiveDecision|null $decision
 * @property string|null $note
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $opening_date
 */
#[Fillable(['property_id', 'submitted_by', 'submitted_at', 'decision', 'note', 'decided_by', 'decided_at', 'opening_date'])]
final class GoLiveReview extends Model
{
    protected $dateFormat = 'Y-m-d H:i:sP';

    /** @return Builder<self> */
    public static function forProperty(Property $property): Builder
    {
        return self::query()->where('property_id', $property->id);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'opening_date' => 'immutable_date',
            'decision' => GoLiveDecision::class,
        ];
    }
}
