<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Actions\Staff\InviteFirstOwner;
use App\Enums\Notifications\NotificationType;
use App\Enums\Property\PropertyStatus;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Notifications\Onboarding\OnboardingReminder;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Onboarding\DueReminders;
use App\Services\Onboarding\OnboardingProgress;
use App\Services\Staff\PropertyOwners;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class SendOnboardingReminder
{
    public function __construct(
        private readonly DueReminders $due,
        private readonly PropertyOwners $owners,
        private readonly NotificationPreferences $preferences,
        private readonly OnboardingProgress $progress,
        private readonly InviteFirstOwner $inviteOwner,
    ) {}

    public function __invoke(int $propertyId, CarbonImmutable $at): bool
    {
        return DB::transaction(function () use ($propertyId, $at): bool {
            $property = Property::query()->whereKey($propertyId)->lockForUpdate()->first();
            if ($property === null || $property->status !== PropertyStatus::Onboarding) {
                return false;
            }

            $stage = $this->due->stage($property, $at);

            return $stage > $property->onboarding_reminder_stage && $this->notifyOwner($property, $at, $stage);
        });
    }

    private function notifyOwner(Property $property, CarbonImmutable $at, int $stage): bool
    {
        $owner = $this->owners->firstFor($property);

        if ($owner === null) {
            if (! $this->renewSetupLink($property, $at)) {
                return false;
            }

            $property->forceFill(['onboarding_reminder_stage' => $stage])->save();

            return true;
        }

        if (! $owner->hasVerifiedEmail() || $this->preferences->channelsFor($owner, NotificationType::OnboardingReminder, $property) === []) {
            return false;
        }

        $property->forceFill(['onboarding_reminder_stage' => $stage])->save();
        $owner->notify(new OnboardingReminder($property, ($this->progress)($property)->current, $stage));

        return true;
    }

    private function renewSetupLink(Property $property, CarbonImmutable $at): bool
    {
        $invitation = $property->staffInvitations()->open()
            ->whereHas('role', fn (Builder $roles) => $roles->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::Owner))
            ->with('inviter')->latest('id')->lockForUpdate()->first();

        if (! $invitation instanceof StaffInvitation || $invitation->last_sent_at->isAfter($at->subDay())
            || ! $invitation->inviter?->isPlatformAdmin()
            || User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
            return false;
        }

        ($this->inviteOwner)($invitation->inviter, $property, $invitation->email, onboardingReminder: true);

        return true;
    }
}
