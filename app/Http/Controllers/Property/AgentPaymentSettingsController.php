<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdatePropertySettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdateAgentPaymentSettingsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AgentPaymentSettingsController extends Controller
{
    public function edit(Property $property): Response
    {
        $settings = $property->settings()->firstOrFail();

        return Inertia::render('property/settings/agent-payments', [
            'terms' => $settings->only(['agent_deposit_percent', 'agent_deposit_hours', 'agent_full_payment_days']),
        ]);
    }

    public function update(
        UpdateAgentPaymentSettingsRequest $request,
        Property $property,
        UpdatePropertySettings $updateSettings,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateSettings($actor, $property, $request->validated());

        Toast::success(__('Agent payment terms saved.'));

        return to_route('property.settings.agent-payments', ['property' => $property->code]);
    }
}
