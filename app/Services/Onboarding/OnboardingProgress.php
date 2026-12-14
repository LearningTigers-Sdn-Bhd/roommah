<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\ProgressData;
use App\Data\Onboarding\StepData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Onboarding\Step;
use App\Enums\Onboarding\StepState;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class OnboardingProgress
{
    public function __construct(private readonly BasicRateProgress $basicRates) {}

    public function __invoke(Property $property): ProgressData
    {
        $property->loadMissing('settings');
        $skips = DB::table('onboarding_skips')->where('property_id', $property->id)->pluck('step')->all();

        $steps = [];
        $current = Step::Review;
        $done = $total = 0;

        foreach (Step::cases() as $step) {
            $blockedBy = $this->blockedBy($step, $steps);
            $skipped = $step->skippable() && in_array($step->value, $skips, true);
            $state = match (true) {
                $blockedBy !== null => StepState::Locked,
                $step === Step::Review => $done === $total ? StepState::Done : StepState::InProgress,
                $skipped && $step !== Step::Taxes => StepState::Done,
                default => $this->check($property, $step, $skipped),
            };

            $steps[$step->value] = new StepData($step, $step->label(), $state, $step->required(), $step->skippable(), $skipped, $blockedBy, $step->settingsRoutes());
            if ($step->required()) {
                $total++;
                $done += (int) ($state === StepState::Done);
                if ($current === Step::Review && $state !== StepState::Done && $state !== StepState::Locked) {
                    $current = $step;
                }
            }
        }

        return new ProgressData($current, $done, $total, array_values($steps));
    }

    /** @param array<string, StepData> $steps */
    private function blockedBy(Step $step, array $steps): ?Step
    {
        foreach ($step->dependencies() as $dependency) {
            if ($steps[$dependency->value]->state !== StepState::Done) {
                return $dependency;
            }
        }

        return null;
    }

    public function check(Property $property, Step $step, bool $skipped): StepState
    {
        return match ($step) {
            Step::Basics => $this->basics($property),
            Step::Rooms => $this->rooms($property),
            Step::BasicRate => ($this->basicRates)($property),
            Step::CheckIn => $this->doneWhen($this->hasCheckInEssentials($property)),
            Step::RoomTypes => $this->doneWhen($property->roomTypes()->active()->exists()),
            Step::Taxes => $this->doneWhen($skipped || $property->taxes()->enabled()->exists()),
            Step::PaymentMethods => $this->doneWhen($property->paymentMethods()->active()
                ->whereIn('type', PaymentMethodType::addableCases())->exists()),
            Step::Companies => $this->doneWhen(Company::query()->where('property_id', $property->id)->active()->exists()),
            Step::Team => $this->doneWhen($this->hasTeam($property)),
            Step::ChargeItems => $this->doneWhen($property->chargeItems()->active()->whereNotNull('default_amount')->exists()),
            Step::Discounts => $this->doneWhen($property->discounts()->active()->exists()),
            Step::Review => StepState::NotStarted,
        };
    }

    private function basics(Property $property): StepState
    {
        return $property->type !== null && $property->settings !== null
            && filled($property->name) && filled($property->address_line1)
            && filled($property->city) && filled($property->country_code)
            ? StepState::Done : StepState::InProgress;
    }

    private function hasCheckInEssentials(Property $property): bool
    {
        $settings = $property->settings;

        return $settings !== null && filled($settings->check_in_time) && filled($settings->check_out_time)
            && TermsDocument::query()->where('property_id', $property->id)
                ->ofKind(TermsDocumentKind::RegistrationTerms)->where('is_default', true)
                ->whereHas('versions')->exists();
    }

    private function hasTeam(Property $property): bool
    {
        return $property->staffInvitations()->open()->where('expires_at', '>', now())
            ->whereHas('role', fn (Builder $roles) => $roles->where('property_id', $property->id)
                ->where(fn (Builder $role) => $role->whereNull('default_role')->orWhere('default_role', '<>', DefaultRoleEnum::Owner)))
            ->exists()
            || $property->memberships()->active()->whereHas('user', fn (Builder $users) => $users
                ->whereNull('deactivated_at')->whereNotExists(fn (QueryBuilder $roles) => $roles
                ->selectRaw('1')->from('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereColumn('model_has_roles.model_id', 'users.id')
                ->where('model_has_roles.model_type', (new User)->getMorphClass())
                ->where('model_has_roles.property_id', $property->id)
                ->where('roles.property_id', $property->id)
                ->where('roles.default_role', DefaultRoleEnum::Owner)))
                ->exists();
    }

    private function rooms(Property $property): StepState
    {
        $roomTypes = $property->roomTypes()->active();
        $withRooms = (clone $roomTypes)->whereHas('rooms', fn (Builder $rooms) => $rooms
            ->active()->where('property_id', $property->id))->count();

        if ($withRooms === 0) {
            return StepState::NotStarted;
        }

        $needsRooms = $withRooms !== $roomTypes->count();
        $needsBeds = $property->rooms()->active()
            ->whereHas('roomType', fn (Builder $types) => $types->active()->where('property_id', $property->id)->where('sell_unit', SellUnit::Bed))
            ->whereDoesntHave('beds', fn (Builder $beds) => $beds->active())->exists();

        return $needsRooms || $needsBeds ? StepState::InProgress : StepState::Done;
    }

    private function doneWhen(bool $condition): StepState
    {
        return $condition ? StepState::Done : StepState::NotStarted;
    }
}
