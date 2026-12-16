<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\AiAssistant\AiScope;
use App\Models\Property\Property;
use App\Services\AiAssistant\AssistantAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

final class HandleSelfCheckInInertiaRequests extends Middleware
{
    public function __construct(private readonly AssistantAccess $assistant) {}

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        Inertia::flushShared();
        Inertia::pullFlashed($request);

        $property = $request->route('property');

        return ['aiAssistant' => $property instanceof Property && $this->assistant->available($property, AiScope::Concierge)];
    }
}
