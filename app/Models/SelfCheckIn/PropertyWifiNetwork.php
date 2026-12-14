<?php

declare(strict_types=1);

namespace App\Models\SelfCheckIn;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $ssid
 * @property string|null $password
 */
#[Fillable(['property_id', 'ssid', 'password', 'active'])]
#[Hidden(['password'])]
final class PropertyWifiNetwork extends Model
{
    protected function casts(): array
    {
        return ['password' => 'encrypted', 'active' => 'boolean'];
    }
}
