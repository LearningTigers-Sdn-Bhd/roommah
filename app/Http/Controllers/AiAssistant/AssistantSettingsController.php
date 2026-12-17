<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\ConfigureAssistant;
use App\Actions\AiAssistant\RotateAiConnection;
use App\Http\Controllers\Controller;
use App\Http\Requests\AiAssistant\AiConnectionRequest;
use App\Http\Requests\AiAssistant\AssistantSettingsRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\AiAssistant\AiUsage;
use App\Services\AiAssistant\AssistantSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class AssistantSettingsController extends Controller
{
    public function show(Property $property, AssistantSettings $settings): JsonResponse
    {
        return response()->json($settings->for($property));
    }

    public function usage(Property $property, AiUsage $usage): JsonResponse
    {
        return response()->json($usage->log($property));
    }

    public function admin(AssistantSettingsRequest $request, Property $property, ConfigureAssistant $configure): Response
    {
        $configure->admin($property, (bool) $request->validated('active'), $request->scope(), (bool) $request->validated('allowed'));

        return response()->noContent();
    }

    public function hotel(AssistantSettingsRequest $request, Property $property, ConfigureAssistant $configure): Response
    {
        $configure->hotel($property, $request->has('scope') ? $request->scope() : null, (bool) $request->validated('enabled'),
            (int) $request->validated('monthly_cap_micros'), $request->validated('openai_key'));

        return response()->noContent();
    }

    public function connection(AiConnectionRequest $request, Property $property, RotateAiConnection $rotate, ?int $connectionId = null): JsonResponse|Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $token = $rotate($property, $actor, $connectionId, $request->validated('name'), $request->validated('expiry'));

        return $token === null ? response()->noContent() : response()->json(['token' => $token], 201)->header('Cache-Control', 'private, no-store');
    }
}
