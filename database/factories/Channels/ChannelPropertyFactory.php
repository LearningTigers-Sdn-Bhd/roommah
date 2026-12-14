<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Enums\Channels\ChannelPropertyStatus;
use App\Enums\Channels\ChannelProvider;
use App\Models\Channels\ChannelProperty;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChannelProperty>
 */
final class ChannelPropertyFactory extends Factory
{
    protected $model = ChannelProperty::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'provider' => ChannelProvider::Channex,
            'external_property_id' => fake()->unique()->uuid(),
            'status' => ChannelPropertyStatus::Synced,
            'paused_until' => null,
            'structure_synced_at' => now(),
            'changes_sent_at' => null,
            'full_synced_at' => null,
            'last_error' => null,
        ];
    }

    public function error(): static
    {
        return $this->state(['status' => ChannelPropertyStatus::Error, 'last_error' => 'Channex refused the request.']);
    }
}
