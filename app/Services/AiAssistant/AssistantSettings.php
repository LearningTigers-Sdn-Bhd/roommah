<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Features\AiAssistant;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\AiAssistant\PropertyAiScope;
use App\Models\Property\Property;
use Laravel\Pennant\Feature;

final class AssistantSettings
{
    public function __construct(private readonly AiUsage $usage) {}

    /** @return array<string, mixed> */
    public function for(Property $property): array
    {
        $cap = PropertyAiCredential::query()->where('property_id', $property->id)->value('monthly_cap_micros');

        return ['active' => Feature::for($property)->active(AiAssistant::class), 'key_configured' => $cap !== null,
            'monthly_cap_micros' => $cap === null ? (int) config('ai-assistant.default_monthly_cap_micros') : (int) $cap,
            'month_cost_micros' => $this->usage->spent($property),
            'scopes' => PropertyAiScope::query()->where('property_id', $property->id)->orderBy('scope')->get(['scope', 'allowed', 'enabled'])->toArray()];
    }
}
