<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Platform\PartnerStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Platform\Partner;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AssignPropertyPartner
{
    public function __invoke(User $actor, Property $property, ?int $partnerId): void
    {
        DB::transaction(function () use ($actor, $property, $partnerId): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            if ($locked->partner_id === $partnerId) {
                return;
            }

            if ($partnerId !== null && ! Partner::query()->whereKey($partnerId)->where('status', PartnerStatus::Active)->lockForUpdate()->first()) {
                throw ActionRefused::because(__('Choose an active partner.'), 'partner_unavailable');
            }

            $before = $locked->partner_id;
            $locked->forceFill(['partner_id' => $partnerId])->save();

            activity()->performedOn($locked)->causedBy($actor)->event('property.partner-assigned')
                ->withProperties(['from' => $before, 'to' => $partnerId])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })->log('Property partner assignment changed');
        });
    }
}
