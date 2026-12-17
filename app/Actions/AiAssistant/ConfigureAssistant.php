<?php

declare(strict_types=1);

namespace App\Actions\AiAssistant;

use App\Enums\AiAssistant\AiScope;
use App\Exceptions\ActionRefused;
use App\Features\AiAssistant;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\AiAssistant\PropertyAiScope;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use SensitiveParameter;

final class ConfigureAssistant
{
    public function admin(Property $property, bool $active, AiScope $scope, bool $allowed): void
    {
        DB::transaction(static function () use ($property, $active, $scope, $allowed): void {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            $grant = PropertyAiScope::query()->where('property_id', $property->id)->where('scope', $scope)->first() ?? new PropertyAiScope;
            $grant->property()->associate($property);
            $grant->fill(['scope' => $scope, 'allowed' => $allowed])->save();
            $feature = Feature::for($property);
            $active ? $feature->activate(AiAssistant::class) : $feature->deactivate(AiAssistant::class);
        });
    }

    public function hotel(Property $property, ?AiScope $scope, bool $enabled, int $cap, #[SensitiveParameter] ?string $key): void
    {
        DB::transaction(static function () use ($property, $scope, $enabled, $cap, $key): void {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();
            abort_unless(Feature::for($property)->active(AiAssistant::class), 404);
            $query = PropertyAiCredential::query()->where('property_id', $property->id);
            if ($key !== null) {
                $credential = $query->first() ?? new PropertyAiCredential;
                $credential->property()->associate($property);
                $credential->fill(['openai_key' => $key, 'monthly_cap_micros' => $cap])->save();
            } else {
                $query->update(['monthly_cap_micros' => $cap]);
            }
            if ($scope === null) {
                if ($key === null && ! $query->exists()) {
                    throw ActionRefused::because(__('Enter an OpenAI API key first.'), 'ai_key_missing', 422);
                }

                return;
            }
            $updated = PropertyAiScope::query()->where('property_id', $property->id)
                ->where('scope', $scope)->where('allowed', true)->update(['enabled' => $enabled]);
            if ($enabled && $updated === 0) {
                throw ActionRefused::because(__('This assistant feature is not available for your property. Ask Roommah support to allow it.'), 'ai_scope_not_allowed', 422);
            }
        });
    }
}
