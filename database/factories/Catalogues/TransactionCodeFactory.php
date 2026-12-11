<?php

declare(strict_types=1);

namespace Database\Factories\Catalogues;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionCode>
 */
final class TransactionCodeFactory extends Factory
{
    protected $model = TransactionCode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'system_key' => null,
            'code' => 'CODE_'.fake()->unique()->numberBetween(1000, 999999),
            'name' => fake()->words(2, true),
            'kind' => TransactionKind::Charge,
            'category' => TransactionCategory::Other,
            'gl_account_code' => null,
            'is_system' => false,
            'active' => true,
        ];
    }

    public function system(SystemTransactionCode $code): static
    {
        return $this->state(fn (): array => [
            'system_key' => $code->value,
            'code' => $code->code(),
            'name' => $code->label(),
            'kind' => $code->kind(),
            'category' => $code->category(),
            'is_system' => true,
        ]);
    }
}
