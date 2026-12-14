<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetOwnerRevenueBase
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Sets where an owner's revenue starts. Issued statements keep the base they were issued with.
     */
    public function __invoke(Property $property, User $actor, OwnerRevenueBase $base): bool
    {
        return DB::transaction(function () use ($property, $actor, $base): bool {
            $settings = PropertySetting::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $settings->owner_revenue_base = $base;

            if (! $settings->isDirty()) {
                return false;
            }

            $settings->save();

            ($this->log)($settings, $actor, $property->id, 'owner-statement.revenue-base-set', 'Owner revenue base set', ['revenue_base' => $base->value]);

            return true;
        });
    }
}
