<?php

declare(strict_types=1);

namespace Database\Factories\Accounts;

use App\Models\Accounts\UserTrustedDevice;
use App\Models\User;
use App\Services\Accounts\TrustedDevices;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserTrustedDevice>
 */
final class UserTrustedDeviceFactory extends Factory
{
    protected $model = UserTrustedDevice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token_hash' => hash('sha256', Str::random(40)),
            'device_name' => 'Chrome on macOS',
            'last_used_at' => now(),
            'expires_at' => now()->addDays(TrustedDevices::TRUST_DAYS),
        ];
    }
}
