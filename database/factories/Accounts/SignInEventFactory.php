<?php

declare(strict_types=1);

namespace Database\Factories\Accounts;

use App\Enums\Accounts\SignInResult;
use App\Models\Accounts\SignInEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SignInEvent>
 */
final class SignInEventFactory extends Factory
{
    protected $model = SignInEvent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ipAddress = $this->faker->ipv4();

        return [
            'user_id' => User::factory(),
            'result' => SignInResult::Succeeded,
            'ip_address' => $ipAddress,
            'ip_address_hash' => SignInEvent::hashIp($ipAddress),
            'country_code' => 'MY',
            'city' => 'Kota Kinabalu',
            'region' => 'Sabah',
            'asn' => 4788,
            'os' => 'macOS',
            'browser' => 'Chrome',
            'occurred_at' => now(),
            'last_active_at' => now(),
            'signed_out_at' => null,
        ];
    }
}
