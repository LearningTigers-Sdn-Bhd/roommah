<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Onboarding\Step;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\OnboardingProgress;
use Illuminate\Support\Facades\DB;

final class SetStepSkip
{
    public function __construct(
        private readonly OnboardingProgress $progress,
        private readonly RecordSetupActivity $recordActivity,
    ) {}

    public function __invoke(Property $property, User $owner, Step $step, bool $skip): void
    {
        DB::transaction(function () use ($property, $owner, $step, $skip): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            if ($locked->status !== PropertyStatus::Onboarding || ! $step->skippable()) {
                throw ActionRefused::because(__('This step cannot be skipped. Open the setup checklist to continue.'), 'step_not_skippable');
            }

            $stepData = collect(($this->progress)($locked)->steps)->firstWhere('step', $step);
            if ($stepData?->blockedBy !== null) {
                throw ActionRefused::because(__('Finish :step first.', ['step' => $stepData->blockedBy->label()]), 'step_locked');
            }

            $changed = $skip
                ? DB::table('onboarding_skips')->insertOrIgnore([
                    'property_id' => $locked->id, 'step' => $step->value, 'skipped_by' => $owner->id, 'skipped_at' => now(),
                ])
                : DB::table('onboarding_skips')->where('property_id', $locked->id)->where('step', $step->value)->delete();

            if ($changed > 0) {
                ($this->recordActivity)($locked);
            }
        });
    }
}
