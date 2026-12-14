<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Models\Property\Property;
use App\Models\SelfCheckIn\PropertyWifiNetwork;
use SensitiveParameter;

final class SaveWifiNetwork
{
    public function __invoke(Property $property, string $ssid, #[SensitiveParameter] ?string $password, bool $active): void
    {
        PropertyWifiNetwork::query()->updateOrCreate(['property_id' => $property->id, 'ssid' => $ssid], [
            'password' => $password,
            'active' => $active,
        ]);
    }
}
