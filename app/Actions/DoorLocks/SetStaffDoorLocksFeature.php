<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Features\DoorLocks;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class SetStaffDoorLocksFeature
{
    public function __construct(private SetDoorLocksEnabled $setEnabled) {}

    public function __invoke(Property $property, bool $enabled): void
    {
        DB::transaction(function () use ($property, $enabled): void {
            $flag = Feature::for($property);
            if ($enabled) {
                $flag->activate(DoorLocks::class);
            } else {
                ($this->setEnabled)($property, false);
                $flag->deactivate(DoorLocks::class);
            }

            activity()->performedOn($property)->event('door-locks.feature-changed')->withProperties(['enabled' => $enabled])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('Door locks feature changed');
        });
    }
}
