<?php

declare(strict_types=1);

namespace Database\Factories\Payments;

use App\Models\Payments\GatewayRefund;
use App\Models\Payments\GatewayRefundPart;
use App\Models\Payments\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewayRefundPart>
 */
final class GatewayRefundPartFactory extends Factory
{
    protected $model = GatewayRefundPart::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gateway_refund_id' => GatewayRefund::factory(),
            'payment_id' => Payment::factory(),
            'amount' => '432.00',
        ];
    }
}
