<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Enums\Property\Locale;
use App\Enums\Property\WeekendNights;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SeedPropertyDefaults
{
    public function __construct(
        private SeedAgeGroups $seedAgeGroups,
    ) {}

    /**
     * Idempotently seed settings and age groups for a property.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked->settings()->firstOrCreate(
                [],
                [
                    'currency' => 'MYR',
                    'time_zone' => 'Asia/Kuala_Lumpur',
                    'default_locale' => Locale::English,
                    'check_in_time' => '15:00:00',
                    'check_out_time' => '11:00:00',
                    'arrival_grace_minutes' => 0,
                    'auto_assign_rooms' => true,
                    'weekend_nights' => WeekendNights::FriSat,
                    'allow_support_access' => true,
                    'allow_support_money_corrections' => true,
                ],
            );

            ($this->seedAgeGroups)($locked);
        });
    }
}
