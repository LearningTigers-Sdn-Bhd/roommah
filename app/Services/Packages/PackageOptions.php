<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Features\Facilities;
use App\Features\Packages;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanActivity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Reservations\Contracts\PackageStayLookup;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final readonly class PackageOptions implements PackageStayLookup
{
    public function __construct(private PackageItinerary $itinerary, private CompanyRateAccess $access) {}

    public function isStay(Property $property, Reservation $reservation): bool
    {
        return Feature::for($property)->active(Packages::class) && DB::table('package_stays')->where('property_id', $property->id)->where('reservation_id', $reservation->id)->exists();
    }

    /** @return array<string,mixed> */
    public function plans(Property $property, bool $tour, ?int $companyId = null): array
    {
        $company = $companyId === null ? null : Company::query()->where('property_id', $property->id)
            ->findOrFail($companyId, ['id', 'market']);
        $plans = RatePlan::query()->where('property_id', $property->id)->active()->packages()
            ->when($tour, fn ($q) => $q->where('fixed_nights', 0)->whereNotNull('tour_facility_id'), fn ($q) => $q->where('fixed_nights', '>', 0))
            ->where(function ($query) use ($company): void {
                $query->where('company_access', CompanyAccess::Everyone);
                if ($company !== null) {
                    $query->orWhere(fn ($rates) => $rates
                        ->whereIn('company_market', CompanyRateMarket::valuesOfferedTo($company->market))
                        ->where(fn ($access) => $access
                            ->where(fn ($all) => $all->where('company_access', CompanyAccess::All)->where('company_at_desk', true))
                            ->orWhere(fn ($selected) => $selected->where('company_access', CompanyAccess::Selected)
                                ->whereHas('companies', fn ($rows) => $rows->whereKey($company->id)->where('company_rate_plans.at_desk', true)))));
                }
            })
            ->orderBy('name')->get(['id', 'name', 'fixed_nights']);

        return ['plans' => $plans->map(fn (RatePlan $p) => $p->only(['id', 'name', 'fixed_nights']))->values()->all()];
    }

    /** @return array<string,mixed> */
    public function detail(User $actor, Property $property, RatePlan $plan): array
    {
        abort_unless($plan->property_id === $property->id && $plan->fixed_nights > 0 && $this->access->deskAllows($plan, null), 404);
        $legs = [];
        foreach ($this->itinerary->legs($plan) as $leg) {
            $id = $leg['leg_property_id'];
            $row = ['id' => $id, 'nights' => $leg['default_nights'], 'name' => $leg['third_party_name'] ?? $property->name];
            if ($id && $id !== $property->id) {
                $partner = $this->itinerary->partner($actor, $property, $id);
                $rate = RatePlan::query()->where('property_id', $id)->active()->where('is_complimentary', true)->findOrFail((int) $leg['partner_rate_plan_id']);
                $row['name'] = $partner->name;
                $row['rooms'] = $this->rooms($rate);
            }
            $legs[] = $row;
        }

        return [
            'rooms' => $this->rooms($plan), 'legs' => $legs,
            'activities' => $actor->can('facilities.book') && Feature::for($property)->active(Facilities::class)
                ? RatePlanActivity::query()->where('property_id', $property->id)->where('rate_plan_id', $plan->id)
                    ->with(['facility' => fn ($q) => $q->where('property_id', $property->id)])->orderBy('position')->get()
                    ->map(fn (RatePlanActivity $a) => ['id' => $a->id, 'name' => $a->facility->name, 'day' => $a->day_offset, 'selected' => $a->is_default_selected])->all()
                : [],
        ];
    }

    /** @return array<int,mixed> */
    private function rooms(RatePlan $plan): array
    {
        return array_values($plan->roomTypes()->where('room_types.property_id', $plan->property_id)->active()->orderBy('name')
            ->get(['room_types.id', 'room_types.name'])->map(fn ($room) => $room->only(['id', 'name']))->all());
    }
}
