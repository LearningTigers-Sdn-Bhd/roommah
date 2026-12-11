<?php

declare(strict_types=1);

namespace App\Actions\BusinessDates;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Exceptions\ActionRefused;
use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class OpenBusinessDate
{
    /**
     * Open the first business date for a property. Refuses if the property already has any business date.
     */
    public function __invoke(Property $property, CarbonImmutable $date): BusinessDate
    {
        return DB::transaction(function () use ($property, $date): BusinessDate {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->businessDates()->exists()) {
                throw ActionRefused::because(
                    __('This property already has an open or historical business date.'),
                    'business_date_already_initialized',
                );
            }

            return $locked->businessDates()->create([
                'date' => $date->toDateString(),
                'status' => BusinessDateStatus::Open,
                'opened_at' => now(),
            ]);
        });
    }
}
