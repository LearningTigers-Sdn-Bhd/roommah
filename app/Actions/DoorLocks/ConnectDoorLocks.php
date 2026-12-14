<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Exceptions\ActionRefused;
use App\Integrations\Ttlock\TtlockGateway;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Support\Facades\Cache;
use SensitiveParameter;

final class ConnectDoorLocks
{
    public function __construct(private TtlockGateway $gateway) {}

    public function __invoke(Property $property, string $username, #[SensitiveParameter] string $password): void
    {
        Cache::lock('door-locks:connection:'.$property->id, 30)->block(5, function () use ($property, $username, $password): void {
            $connection = DoorLockConnection::query()->firstOrNew(['property_id' => $property->id]);

            if ($connection->exists && $connection->username !== $username) {
                throw ActionRefused::because(__('Reconnect using the existing TTLock username.'));
            }

            $tokens = $this->gateway->signIn($username, $password);
            $new = ! $connection->exists;
            if ($new) {
                $connection->username = $username;
                $connection->enabled = false;
            }
            $connection->fill([
                'access_token' => $tokens->accessToken,
                'refresh_token' => $tokens->refreshToken,
                'token_expires_at' => now()->addSeconds($tokens->expiresIn),
            ])->save();

            activity()->performedOn($connection)->event($new ? 'door-locks.connected' : 'door-locks.reconnected')
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('TTLock connection saved');
        });
    }
}
