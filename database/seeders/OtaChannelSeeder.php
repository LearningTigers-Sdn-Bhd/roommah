<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Channels\OtaChannel;
use Illuminate\Database\Seeder;

/**
 * The starting OTA channels and the locked Other row. Safe to run again: each row is matched on its code.
 */
final class OtaChannelSeeder extends Seeder
{
    public function run(): void
    {
        $channels = [
            ['code' => 'agoda', 'channex_code' => 'Agoda', 'name' => 'Agoda', 'is_other' => false],
            ['code' => 'booking_com', 'channex_code' => 'BookingCom', 'name' => 'Booking.com', 'is_other' => false],
            ['code' => 'hostelworld', 'channex_code' => 'Hostelworld', 'name' => 'Hostelworld', 'is_other' => false],
            ['code' => 'expedia', 'channex_code' => 'Expedia', 'name' => 'Expedia', 'is_other' => false],
            ['code' => 'airbnb', 'channex_code' => 'AirBNB', 'name' => 'Airbnb', 'is_other' => false],
            ['code' => 'other', 'channex_code' => null, 'name' => 'Other', 'is_other' => true],
        ];

        foreach ($channels as $position => $channel) {
            OtaChannel::query()->updateOrCreate(
                ['code' => $channel['code']],
                [
                    'name' => $channel['name'],
                    'channex_code' => $channel['channex_code'],
                    'sort_order' => $position + 1,
                    'is_other' => $channel['is_other'],
                ],
            );
        }
    }
}
