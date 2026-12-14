<?php

declare(strict_types=1);

namespace Database\Factories\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArAllocation>
 */
final class ArAllocationFactory extends Factory
{
    protected $model = ArAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ar_payment_id' => ArPayment::factory(),
            'ar_invoice_id' => fn (array $attributes): int => ArInvoice::factory()->create([
                'property_id' => ArPayment::query()->whereKey($attributes['ar_payment_id'])->value('property_id'),
                'company_id' => ArPayment::query()->whereKey($attributes['ar_payment_id'])->value('company_id'),
            ])->id,
            'property_id' => fn (array $attributes): int => (int) ArPayment::query()->whereKey($attributes['ar_payment_id'])->value('property_id'),
            'posted_on' => '2026-10-14',
            'amount' => '100.00',
            'created_by' => null,
        ];
    }
}
