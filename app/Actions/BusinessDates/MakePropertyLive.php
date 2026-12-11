<?php

declare(strict_types=1);

namespace App\Actions\BusinessDates;

use App\Enums\Property\PropertyStatus;
use App\Events\BusinessDates\PropertyWentLive;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\DB;

final class MakePropertyLive
{
    public function __construct(
        private PropertyToday $propertyToday,
        private OpenBusinessDate $openBusinessDate,
        private GenerateDocumentPrefix $generateDocumentPrefix,
        private PropertyOwners $owners,
    ) {}

    /**
     * Transition an Onboarding property to Live and open its first business date
     * (today in the property's time zone). Phase 20 replaces this with approval.
     */
    public function __invoke(User $admin, Property $property): Property
    {
        return DB::transaction(function () use ($admin, $property): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->status !== PropertyStatus::Onboarding || ! $locked->status->canTransitionTo(PropertyStatus::Live)) {
                throw ActionRefused::because(
                    __('Only a property in Onboarding status can be made live.'),
                    'property_cannot_go_live',
                );
            }

            if (! $this->owners->hasActiveOwner($locked)) {
                throw ActionRefused::because(
                    __('This property has no Owner yet. Wait until the Owner accepts the invitation, or send a new one.'),
                    'property_has_no_owner',
                );
            }

            ($this->generateDocumentPrefix)($locked);

            $firstDate = $this->propertyToday->date($locked);

            $locked->forceFill([
                'status' => PropertyStatus::Live,
                'went_live_at' => now(),
            ])->save();

            $businessDate = ($this->openBusinessDate)($locked, $firstDate);

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('property.went-live')
                ->withProperties([
                    'first_business_date' => $businessDate->date->toDateString(),
                ])
                ->tap(function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })
                ->log('Property made live');

            $liveProperty = $locked->refresh();

            PropertyWentLive::dispatch($liveProperty);

            return $liveProperty;
        });
    }
}
