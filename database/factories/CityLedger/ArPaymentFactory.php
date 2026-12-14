<?php

declare(strict_types=1);

namespace Database\Factories\CityLedger;

use App\Models\Catalogues\PaymentMethod;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ArPayment>
 */
final class ArPaymentFactory extends Factory
{
    protected $model = ArPayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => is_int($attributes['company_id'] ?? null)
                ? (int) Company::query()->whereKey($attributes['company_id'])->value('property_id')
                : Property::factory()->create()->id,
            'company_id' => fn (array $attributes): int => Company::factory()->create(['property_id' => $attributes['property_id']])->id,
            'payment_method_id' => fn (array $attributes): int => PaymentMethod::factory()->create(['property_id' => $attributes['property_id']])->id,
            'amount' => '500.00',
            'received_on' => CarbonImmutable::parse('2026-10-14'),
            'reference' => null,
            'notes' => null,
            'receipt_number' => 'RC-'.fake()->unique()->numerify('#####'),
            'idempotency_key' => (string) Str::uuid(),
            'received_by' => null,
            'voided_at' => null,
            'voided_by' => null,
        ];
    }

    public function voided(): static
    {
        return $this->state(fn (): array => ['voided_at' => now()]);
    }
}
