<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Models\Property\Property;
use App\Models\SelfCheckIn\PropertyWifiNetwork;

final class GuestPropertyServices
{
    /** @return array<string, mixed> */
    public function for(Property $property): array
    {
        $property->loadMissing('settings');
        $wifi = PropertyWifiNetwork::query()->where('property_id', $property->id)->where('active', true)->orderBy('ssid')->get();

        return [
            'name' => $property->name, 'about' => $property->about,
            'email' => $property->contact_email, 'phone' => $property->contact_phone,
            'checkInTime' => $property->settings?->check_in_time, 'checkOutTime' => $property->settings?->check_out_time,
            'wifi' => $wifi->map(static fn (PropertyWifiNetwork $network): array => ['ssid' => $network->ssid, 'password' => $network->password])->all(),
        ];
    }
}
