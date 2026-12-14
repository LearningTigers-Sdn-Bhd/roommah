<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\SendChatMessage;
use App\Ai\AssistantContext;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\AiAssistant\ChatMessageRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Services\AiAssistant\ChatThreads;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

final class GuestChatController extends Controller
{
    public function show(ChatMessageRequest $request, Property $property, ChatThreads $threads): JsonResponse
    {
        $thread = $threads->owned($this->context($request, $property), $this->owner($request), $request->validated('thread_id'));

        return response()->json($threads->show($thread));
    }

    public function store(ChatMessageRequest $request, Property $property, SendChatMessage $send): JsonResponse
    {
        try {
            return response()->json($send($this->context($request, $property), $this->owner($request),
                $request->validated('thread_id'), $request->validated('message'), (bool) $request->validated('handover')), 201);
        } catch (ActionRefused $refusal) {
            return ApiError::response($refusal->errorCode, $refusal->getMessage(), $refusal->status);
        }
    }

    private function context(ChatMessageRequest $request, Property $property): AssistantContext
    {
        return $request->routeIs('ai-assistant.stay.*')
            ? AssistantContext::stay($property, RequireStayAccess::stay($request), RequireStayAccess::grantId($request))
            : AssistantContext::lobby($property);
    }

    private function owner(ChatMessageRequest $request): string
    {
        $session = $request->session();
        $owner = $session->get('ai-assistant.owner');
        if (! is_string($owner)) {
            $session->put('ai-assistant.owner', $owner = Str::random(48));
        }

        return hash('sha256', $owner);
    }
}
