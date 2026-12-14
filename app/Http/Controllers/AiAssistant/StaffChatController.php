<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiAssistant;

use App\Actions\AiAssistant\ResolveChat;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Services\AiAssistant\ChatThreads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

final class StaffChatController extends Controller
{
    public function index(Property $property, ChatThreads $threads): Response
    {
        return Inertia::render('ai-assistant/inbox', ['threads' => $threads->inbox($property)]);
    }

    public function show(Property $property, string $thread, ChatThreads $threads): JsonResponse
    {
        return response()->json($threads->show($threads->escalated($property, $thread)));
    }

    public function resolve(Property $property, string $thread, ChatThreads $threads, ResolveChat $resolve): HttpResponse
    {
        $resolve($threads->escalated($property, $thread));

        return response()->noContent();
    }
}
