<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\RecommendedSetup;
use Illuminate\Support\Facades\DB;

final class DismissRecommendation
{
    public function __construct(private readonly RecommendedSetup $recommendations) {}

    public function __invoke(Property $property, User $actor, string $key): void
    {
        if (! array_any(($this->recommendations)($property), static fn ($item): bool => $item->key === $key)) {
            throw ActionRefused::because(__('Choose an item from the setup checklist.'), 'unknown_setup_item', 404);
        }

        DB::table('recommended_item_dismissals')->insertOrIgnore([
            'property_id' => $property->id, 'item' => $key, 'dismissed_by' => $actor->id, 'dismissed_at' => now(),
        ]);
    }
}
