<?php

declare(strict_types=1);

namespace Database\Factories\Payments;

use App\Enums\Payments\GatewayPaymentStatus;
use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\BookingHold;
use App\Models\Payments\GatewayPayment;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewayPayment>
 */
final class GatewayPaymentFactory extends Factory
{
    protected $model = GatewayPayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'booking_hold_id' => BookingHold::factory(),
            'gateway_account' => 'primary',
            'mode' => PaymentMode::Test,
            'order_id' => 'order_'.fake()->unique()->numerify('########'),
            'gateway_payment_id' => null,
            'amount' => '432.00',
            'status' => GatewayPaymentStatus::Created,
            'return_url' => null,
            'gateway_payload' => null,
        ];
    }
}
