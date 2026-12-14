<?php

declare(strict_types=1);

namespace Database\Factories\Channels;

use App\Models\Channels\OtaChannel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OtaChannel>
 */
final class OtaChannelFactory extends Factory
{
    protected $model = OtaChannel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'code' => Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString(),
            'name' => $name,
            'channex_code' => 'Agoda',
            'sort_order' => fake()->numberBetween(1, 20),
            'is_active' => true,
            'is_other' => false,
        ];
    }
}
