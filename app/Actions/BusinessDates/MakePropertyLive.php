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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class MakePropertyLive
{
    public const int MAX_BACKDATED_DAYS = 7;

    public function __construct(
        private PropertyToday $propertyToday,
        private OpenBusinessDate $openBusinessDate,
        private GenerateDocumentPrefix $generateDocumentPrefix,
        private PropertyOwners $owners,
    ) {}

    /**
     * Transition an Onboarding property to Live and open its first business date
     * (today in the property's time zone unless an administrator approves an earlier date).
     */
    public function __invoke(User $actor, Property $property, ?CarbonImmutable $openingDate = null): Property
    {
        return DB::transaction(function () use ($actor, $property, $openingDate): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->status !== PropertyStatus::Onboarding
                && ! ($locked->status === PropertyStatus::PendingApproval && $openingDate !== null)) {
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

            $today = $this->propertyToday->date($locked);
            $firstDate = $openingDate ?? $today;
            if ($firstDate->toDateString() > $today->toDateString()) {
                throw ActionRefused::because(__('Choose an opening date no later than today at the property.'), 'opening_date_in_future');
            }

            // Older history is import work: every backdated day must pass night audit, and closed periods stay closed.
            $earliest = $today->subDays(self::MAX_BACKDATED_DAYS);
            if ($firstDate->toDateString() < $earliest->toDateString()) {
                throw ActionRefused::because(
                    __('Choose an opening date on or after :date. Enter older stays as current guests or import them.', ['date' => $earliest->toDateString()]),
                    'opening_date_too_early',
                );
            }

            $locked->forceFill([
                'status' => PropertyStatus::Live,
                'went_live_at' => now(),
            ])->save();

            $businessDate = ($this->openBusinessDate)($locked, $firstDate);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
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
