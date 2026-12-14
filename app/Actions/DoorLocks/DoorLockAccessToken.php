<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Integrations\Ttlock\TtlockFailure;
use App\Integrations\Ttlock\TtlockGateway;
use App\Models\DoorLocks\DoorLockConnection;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

final class DoorLockAccessToken
{
    public function __construct(private TtlockGateway $gateway) {}

    public function __invoke(#[\SensitiveParameter] DoorLockConnection $connection): string
    {
        try {
            return Cache::lock('door-locks:connection:'.$connection->property_id, 90)->block(5, function () use ($connection): string {
                $fresh = DoorLockConnection::query()->where('property_id', $connection->property_id)->findOrFail($connection->id);
                if ($fresh->token_expires_at->gt(now()->addMinute())) {
                    return $fresh->access_token;
                }

                $tokens = $this->gateway->refresh($fresh->refresh_token);
                $fresh->update([
                    'access_token' => $tokens->accessToken,
                    'refresh_token' => $tokens->refreshToken,
                    'token_expires_at' => now()->addSeconds($tokens->expiresIn),
                ]);

                return $tokens->accessToken;
            });
        } catch (LockTimeoutException) {
            throw new TtlockFailure(__('Lock connection is busy. Try again shortly.'), true);
        }
    }
}
