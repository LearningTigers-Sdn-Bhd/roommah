<?php

declare(strict_types=1);

namespace App\Services\Property;

use App\Features\BedRoomTypes;
use App\Features\BookingEngine;
use App\Features\ChannelManager;
use App\Features\DoorLocks;
use App\Features\EInvoicing;
use App\Features\Facilities;
use App\Features\Meals;
use App\Features\Packages;
use App\Features\SelfCheckIn;
use App\Features\Transportation;
use App\Features\UnitOwners;
use App\Features\WalkInBooking;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class AdminPropertyFeatures
{
    /**
     * @return array{
     *     dormBeds: bool,
     *     eInvoicing: bool,
     *     bookingEngine: bool,
     *     bookingEngineMode: ?string,
     *     channels: bool,
     *     doorLocks: bool,
     *     facilities: bool,
     *     meals: bool,
     *     packages: bool,
     *     selfCheckIn: bool,
     *     transportationModes: list<string>,
     *     unitOwners: bool,
     *     walkInBooking: bool,
     * }
     */
    public function for(Property $property): array
    {
        $scope = Feature::for($property);
        $scope->load([
            BedRoomTypes::class,
            EInvoicing::class,
            BookingEngine::class,
            ChannelManager::class,
            DoorLocks::class,
            Facilities::class,
            Meals::class,
            Packages::class,
            SelfCheckIn::class,
            Transportation::class,
            UnitOwners::class,
            WalkInBooking::class,
        ]);

        $mode = DB::table('property_booking_sites')
            ->where('property_id', $property->id)
            ->value('mode');

        return [
            'dormBeds' => $scope->active(BedRoomTypes::class),
            'eInvoicing' => $scope->active(EInvoicing::class),
            'bookingEngine' => $scope->active(BookingEngine::class),
            'bookingEngineMode' => is_string($mode) ? $mode : null,
            'channels' => $scope->active(ChannelManager::class),
            'doorLocks' => $scope->active(DoorLocks::class),
            'facilities' => $scope->active(Facilities::class),
            'meals' => $scope->active(Meals::class),
            'packages' => $scope->active(Packages::class),
            'selfCheckIn' => $scope->active(SelfCheckIn::class),
            'transportationModes' => array_map(static fn ($item): string => $item->value, Transportation::modes($property)),
            'unitOwners' => $scope->active(UnitOwners::class),
            'walkInBooking' => $scope->active(WalkInBooking::class),
        ];
    }
}
