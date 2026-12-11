<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Models\Catalogues\TransactionCode;
use App\Models\Catalogues\TransactionCodeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionCodeVersion>
 */
final class TransactionCodeVersionFactory extends Factory
{
    protected $model = TransactionCodeVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => (int) TransactionCode::query()
                ->whereKey($attributes['transaction_code_id'])
                ->value('property_id'),
            'transaction_code_id' => TransactionCode::factory(),
            'code' => 'CODE_'.fake()->unique()->numberBetween(1000, 999999),
            'name' => fake()->words(2, true),
            'effective_from' => now()->toDateString(),
            'changed_by_id' => null,
        ];
    }
}
