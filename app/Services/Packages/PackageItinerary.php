<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PackageItinerary
{
    public function __construct(private StaffProperties $staff) {}

    /** @return list<array<string,mixed>> */
    public function legs(RatePlan $plan): array
    {
        $rows = DB::table('rate_plan_package_legs')->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id)->orderBy('leg_order')->get();

        return array_values($rows->map(fn (object $row): array => (array) $row)->all());
    }

    public function partner(User $actor, Property $seller, int $id): Property
    {
        abort_unless($seller->property_group_id !== null && in_array($id, $this->staff->activePropertyIds($actor), true), 404);
        $partner = Property::query()->where('property_group_id', $seller->property_group_id)->where('status', '<>', PropertyStatus::Suspended)->findOrFail($id);
        $before = getPermissionsTeamId();
        try {
            setPermissionsTeamId($id);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
            abort_unless($actor->can('reservations.manage'), 403);
        } finally {
            setPermissionsTeamId($before);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $partner;
    }

    /** @param list<array<string,mixed>> $legs */
    public function validate(User $actor, RatePlan $plan, array $legs): void
    {
        if (! $legs) {
            return;
        }
        $seen = [];
        foreach ($legs as $leg) {
            $id = (int) ($leg['leg_property_id'] ?? 0);
            $partner = $id && $id !== $plan->property_id;
            if (($id && isset($seen[$id])) || (! $id) !== isset($leg['third_party_name']) || $partner !== isset($leg['partner_rate_plan_id'])) {
                throw ValidationException::withMessages(['legs' => __('Choose each lodge once and specify a complimentary plan only for partners.')]);
            }
            if ($partner) {
                $this->partner($actor, $plan->property, $id);
                RatePlan::query()->where('property_id', $id)->whereNull('fixed_nights')->active()->where('is_complimentary', true)->findOrFail((int) $leg['partner_rate_plan_id']);
            }
            if ($id) {
                $seen[$id] = true;
            }
        }
        if (! isset($seen[$plan->property_id]) || array_sum(array_column($legs, 'default_nights')) !== $plan->fixed_nights) {
            throw ValidationException::withMessages(['legs' => __('Include the selling property and match the package length.')]);
        }
    }
}
