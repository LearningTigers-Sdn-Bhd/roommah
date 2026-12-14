<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\CommissionService;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Commissions\PayoutCycle;
use Illuminate\Support\Facades\DB;

final class StartCommissionPeriod
{
    public function __construct(private readonly PayoutCycle $cycle, private readonly LogCommissionPeriod $log) {}

    public function __invoke(User $admin, Property $property, CommissionService $service, string $startsOn): void
    {
        DB::transaction(function () use ($admin, $property, $service, $startsOn): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($startsOn < $this->cycle->today()->toDateString()) {
                throw ActionRefused::because(__('Choose today or a later date.'), 'commission_period_past');
            }

            $periods = PropertyCommissionPeriod::query()->where('property_id', $property->id)->where('service', $service);
            if ((clone $periods)->whereNull('ends_on')->exists()) {
                throw ActionRefused::because(__('This service already has an open period. Stop or cancel it first.'), 'commission_period_open');
            }
            if ($periods->where('ends_on', '>=', $startsOn)->exists()) {
                throw ActionRefused::because(__('Choose a date after the last period ends.'), 'commission_period_overlap');
            }

            $period = PropertyCommissionPeriod::query()->create([
                'property_id' => $property->id, 'service' => $service, 'starts_on' => $startsOn, 'created_by' => $admin->id,
            ]);
            ($this->log)($property, $admin, $period, 'commission.period-started', 'Commission period started');
        });
    }
}
