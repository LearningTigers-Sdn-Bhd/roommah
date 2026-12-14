<?php

declare(strict_types=1);

namespace Database\Factories\AiAssistant;

use App\Enums\AiAssistant\AiScope;
use App\Models\AiAssistant\PropertyAiScope;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyAiScope> */
final class PropertyAiScopeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['property_id' => Property::factory(), 'scope' => AiScope::Concierge, 'allowed' => false, 'enabled' => false];
    }
}
