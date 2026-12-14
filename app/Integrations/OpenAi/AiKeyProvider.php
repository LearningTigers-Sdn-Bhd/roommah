<?php

declare(strict_types=1);

namespace App\Integrations\OpenAi;

use App\Exceptions\ActionRefused;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\Property\Property;
use App\Services\AiAssistant\AssistantAccess;
use Laravel\Ai\Ai;
use Laravel\Ai\Providers\Provider;

final class AiKeyProvider
{
    public function for(Property $property): Provider
    {
        $key = PropertyAiCredential::query()->where('property_id', $property->id)->first(['openai_key'])?->openai_key;
        if (blank($key)) {
            throw ActionRefused::because(AssistantAccess::UNAVAILABLE, 'ai_unavailable', 404);
        }

        return Ai::build([
            'driver' => 'openai',
            'name' => 'openai-property-'.$property->id,
            'key' => $key,
            'store' => false,
            'models' => ['text' => ['default' => (string) config('ai-assistant.model')]],
        ]);
    }
}
