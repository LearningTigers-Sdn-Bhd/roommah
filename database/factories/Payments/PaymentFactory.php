<?php

declare(strict_types=1);

namespace Database\Factories\Payments;

use App\Enums\Catalogues\TransactionKind;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
final class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio_id' => Folio::factory(),
            'property_id' => fn (array $attributes): int => Folio::query()->whereKey($attributes['folio_id'])->value('property_id'),
            'payment_method_id' => fn (array $attributes): int => PaymentMethod::factory()->create(['property_id' => $attributes['property_id']])->id,
            'amount' => '100.00',
            'purpose' => PaymentPurpose::Settlement,
            'status' => PaymentStatus::Completed,
            'reference' => null,
            'received_on' => '2026-12-12',
            'notes' => null,
            'refund_of_id' => null,
            'refund_reason' => null,
            'voided' => false,
            'receipt_number' => 'RCP-'.fake()->unique()->numerify('######'),
            'folio_line_id' => fn (array $attributes): int => FolioLine::factory()->create([
                'property_id' => $attributes['property_id'],
                'folio_id' => $attributes['folio_id'],
                'kind' => TransactionKind::Payment,
                'description' => 'Payment',
                'unit_amount' => '-100.00',
                'amount' => '-100.00',
            ])->id,
            'surcharge_line_id' => null,
            'received_by' => User::factory(),
            'received_at' => now(),
        ];
    }
}
