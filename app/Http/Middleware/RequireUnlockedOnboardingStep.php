<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Onboarding\RecordSetupActivity;
use App\Enums\Onboarding\Step;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Services\Onboarding\OnboardingProgress;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireUnlockedOnboardingStep
{
    public function __construct(
        private readonly OnboardingProgress $progress,
        private readonly RecordSetupActivity $recordActivity,
    ) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $stepKey): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property, 404);
        $step = Step::from($stepKey);

        if ($step->dependencies() !== []) {
            $stepData = collect(($this->progress)($property)->steps)->firstWhere('step', $step);
            if ($stepData?->blockedBy !== null) {
                throw ActionRefused::because(__('Finish :step first.', ['step' => $stepData->blockedBy->label()]), 'step_locked');
            }
        }

        $response = $next($request);

        if ($response instanceof RedirectResponse && $response->exception === null) {
            ($this->recordActivity)($property);

            return to_route('property.onboarding.show', ['property' => $property, 'step' => $step]);
        }

        return $response;
    }
}
