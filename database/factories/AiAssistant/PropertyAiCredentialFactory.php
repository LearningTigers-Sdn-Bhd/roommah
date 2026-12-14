<?php

declare(strict_types=1);

namespace Database\Factories\AiAssistant;

use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyAiCredential> */
final class PropertyAiCredentialFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['property_id' => Property::factory(), 'openai_key' => 'fake-ai-key-'.fake()->uuid()];
    }
}
