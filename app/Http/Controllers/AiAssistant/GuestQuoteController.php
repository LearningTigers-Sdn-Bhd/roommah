<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\CreateConciergeQuote;
use App\Ai\AssistantContext;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\AiAssistant\CreateQuoteRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use Illuminate\Http\JsonResponse;

final class GuestQuoteController extends Controller
{
    public function __invoke(CreateQuoteRequest $request, Property $property, CreateConciergeQuote $create): JsonResponse
    {
        $context = $request->routeIs('ai-assistant.stay.quotes.store')
            ? AssistantContext::stay($property, RequireStayAccess::stay($request), RequireStayAccess::grantId($request))
            : AssistantContext::lobby($property);

        try {
            return response()->json($create($context, $request->arrival(), $request->departure(), $request->line()), 201);
        } catch (ActionRefused $refusal) {
            return ApiError::response($refusal->errorCode, $refusal->getMessage(), $refusal->status);
        }
    }
}
