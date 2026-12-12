<?php

declare(strict_types=1);

namespace Database\Factories\Guests;

use App\Models\Guests\Guest;
use App\Models\Guests\GuestNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GuestNote>
 */
final class GuestNoteFactory extends Factory
{
    protected $model = GuestNote::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory(),
            'author_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
