<?php

declare(strict_types=1);

namespace Database\Factories\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArInvoice>
 */
final class ArInvoiceFactory extends Factory
{
    protected $model = ArInvoice::class;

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
            'folio_id' => null,
            'credit_for_invoice_id' => null,
            'type' => ArInvoiceType::Invoice,
            'number' => 'INV-'.fake()->unique()->numerify('#####'),
            'issued_on' => CarbonImmutable::parse('2026-10-14'),
            'due_on' => CarbonImmutable::parse('2026-11-13'),
            'amount' => '1000.00',
            'reason' => null,
            'status' => ArInvoiceStatus::Open,
            'created_by' => null,
            'document' => [],
        ];
    }

    public function creditNote(ArInvoice $invoice): static
    {
        return $this->state(fn (): array => [
            'property_id' => $invoice->property_id,
            'company_id' => $invoice->company_id,
            'credit_for_invoice_id' => $invoice->id,
            'type' => ArInvoiceType::CreditNote,
            'number' => 'CN-'.fake()->unique()->numerify('#####'),
            'due_on' => null,
            'amount' => '-100.00',
            'reason' => 'Goodwill discount',
            'status' => ArInvoiceStatus::Settled,
        ]);
    }
}
