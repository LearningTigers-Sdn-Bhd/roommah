<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Ai;

use App\Actions\AiAssistant\SendChatMessage;
use App\Ai\AssistantContext;
use App\Enums\AiAssistant\AiOutcome;
use App\Http\Controllers\Controller;
use App\Http\Requests\AiAssistant\ApiMessageRequest;
use App\Models\AiAssistant\AiConnection;
use App\Models\Property\Property;
use Illuminate\Http\JsonResponse;

final class MessageController extends Controller
{
    public function __invoke(ApiMessageRequest $request, Property $property, SendChatMessage $send): JsonResponse
    {
        $connection = $request->attributes->get('ai_connection');
        abort_unless($connection instanceof AiConnection && $connection->property_id === $property->id, 404);
        $owner = hash('sha256', 'ai-connection:'.$connection->id);
        $result = $send(AssistantContext::api($property, $connection), $owner, $request->validated('thread_id'),
            $request->validated('message'), (bool) $request->validated('handover'), $request->validated('request_key'));

        return response()->json(['thread_id' => $result['thread']->id, 'reply' => $result['turn']->reply,
            'escalated' => $result['turn']->outcome === AiOutcome::Escalated->value])->header('Cache-Control', 'private, no-store');
    }
}
