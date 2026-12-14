<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Models\Property\Property;
use App\Models\Property\PropertySetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetUnitOwnerAmountsVisible
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    public function __invoke(Property $property, User $actor, bool $visible): bool
    {
        return DB::transaction(function () use ($property, $actor, $visible): bool {
            $settings = PropertySetting::query()->where('property_id', $property->id)->lockForUpdate()->firstOrFail();
            $settings->unit_owner_show_amounts = $visible;

            if (! $settings->isDirty()) {
                return false;
            }

            $settings->save();

            ($this->log)($settings, $actor, $property->id, 'unit-owner.amounts-visibility-set', 'Owner amount visibility set', ['visible' => $visible]);

            return true;
        });
    }
}
