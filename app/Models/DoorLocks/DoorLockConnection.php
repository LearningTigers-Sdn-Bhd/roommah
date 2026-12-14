<?php

declare(strict_types=1);

namespace App\Models\DoorLocks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $property_id
 * @property string $username
 * @property string $access_token
 * @property string $refresh_token
 * @property CarbonImmutable $token_expires_at
 * @property CarbonImmutable|null $last_synced_at
 * @property bool $enabled
 */
#[Fillable(['property_id', 'username', 'access_token', 'refresh_token', 'token_expires_at', 'last_synced_at', 'enabled'])]
#[Hidden(['access_token', 'refresh_token'])]
final class DoorLockConnection extends Model
{
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
            'enabled' => 'boolean',
        ];
    }
}
