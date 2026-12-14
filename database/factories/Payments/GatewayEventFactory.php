<?php

declare(strict_types=1);

namespace Database\Factories\Payments;

use App\Enums\Payments\PaymentMode;
use App\Models\Payments\GatewayEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GatewayEvent>
 */
final class GatewayEventFactory extends Factory
{
    protected $model = GatewayEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gateway_account' => 'primary',
            'mode' => PaymentMode::Test,
            'event_id' => 'evt_'.fake()->unique()->numerify('########'),
            'event_type' => 'order.paid',
            'payload' => [],
            'processed_at' => null,
        ];
    }
}
