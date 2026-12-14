<?php

declare(strict_types=1);

namespace Database\Factories\Payments;

use App\Enums\Payments\GatewayRefundStatus;
use App\Models\Payments\GatewayPayment;
use App\Models\Payments\GatewayRefund;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewayRefund>
 */
final class GatewayRefundFactory extends Factory
{
    protected $model = GatewayRefund::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => fn (array $attributes): int => GatewayPayment::query()->whereKey($attributes['gateway_payment_id'])->value('property_id'),
            'gateway_payment_id' => GatewayPayment::factory(),
            'gateway_refund_id' => null,
            'idempotency_key' => 'refund:'.fake()->unique()->uuid(),
            'amount' => '432.00',
            'status' => GatewayRefundStatus::Pending,
            'attempts' => 1,
            'reason' => null,
            'failure_reason' => null,
            'requested_by' => null,
            'gateway_payload' => null,
        ];
    }
}
