<?php

declare(strict_types=1);

namespace App\Actions\Commissions;

use App\Enums\Commissions\CommissionEntryType;
use App\Exceptions\ActionRefused;
use App\Models\Commissions\CommissionEntry;
use App\Models\Commissions\PropertyCommissionPeriod;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Commissions\PayoutCycle;
use Illuminate\Support\Facades\DB;

final class CancelCommissionPeriod
{
    public function __construct(private readonly PayoutCycle $cycle, private readonly LogCommissionPeriod $log) {}

    public function __invoke(User $admin, Property $property, int $periodId): void
    {
        DB::transaction(function () use ($admin, $property, $periodId): void {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $period = PropertyCommissionPeriod::query()->where('property_id', $property->id)->findOrFail($periodId);

            if ($period->starts_on->toDateString() <= $this->cycle->today()->toDateString()) {
                throw ActionRefused::because(__('This period has already started. Stop it instead.'), 'commission_period_started');
            }
            if ($this->hasEntries($period)) {
                throw ActionRefused::because(__('This period already has commission entries. Stop it instead.'), 'commission_period_used');
            }

            $period->delete();
            ($this->log)($property, $admin, $period, 'commission.period-cancelled', 'Commission period cancelled');
        });
    }

    private function hasEntries(PropertyCommissionPeriod $period): bool
    {
        // Entries record the reservation, not the period. Match the latest unit departure, as recording does.
        $departures = ReservationUnit::query()->where('property_id', $period->property_id)
            ->groupBy('reservation_id')->selectRaw('reservation_id')
            ->havingRaw('max(departure_date) >= ?', [$period->starts_on->toDateString()])
            ->when($period->ends_on, fn ($query, $endsOn) => $query->havingRaw('max(departure_date) <= ?', [$endsOn->toDateString()]));

        return CommissionEntry::query()->where('property_id', $period->property_id)
            ->where('service', $period->service)->where('type', CommissionEntryType::Commission)
            ->whereIn('reservation_id', $departures)
            ->exists();
    }
}
