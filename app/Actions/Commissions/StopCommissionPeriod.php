<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Exceptions\ActionRefused;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Commissions\PayoutCycle;
use Illuminate\Support\Facades\DB;

final class StopCommissionPeriod
{
    public function __construct(private readonly PayoutCycle $cycle, private readonly LogCommissionPeriod $log) {}

    public function __invoke(User $admin, Property $property, int $periodId, string $endsOn): void
    {
        DB::transaction(function () use ($admin, $property, $periodId, $endsOn): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $period = PropertyCommissionPeriod::query()->where('property_id', $property->id)->findOrFail($periodId);

            if ($period->ends_on !== null) {
                throw ActionRefused::because(__('This period has already been stopped.'), 'commission_period_stopped');
            }
            if ($endsOn < $this->cycle->today()->toDateString()) {
                throw ActionRefused::because(__('Choose today or a later date.'), 'commission_period_past');
            }
            if ($endsOn < $period->starts_on->toDateString()) {
                throw ActionRefused::because(__('Choose a date on or after the start date.'), 'commission_period_before_start');
            }

            $period->update(['ends_on' => $endsOn]);
            ($this->log)($property, $admin, $period, 'commission.period-stopped', 'Commission period stopped');
        });
    }
}
