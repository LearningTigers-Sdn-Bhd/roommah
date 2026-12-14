<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Ai;

use App\Enums\BookingEngine\BookingClientType;
use App\Http\Controllers\Controller;
use App\Models\BookingEngine\BookingClient;
use App\Models\Property\Property;
use App\Services\AiAssistant\ConciergeQuotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class QuoteCheckoutController extends Controller
{
    public function __invoke(Request $request, ConciergeQuotes $quotes): JsonResponse
    {
        $client = $request->attributes->get('booking_client');
        $property = $request->attributes->get('booking_property');
        $token = $request->route('token');
        abort_unless($client instanceof BookingClient && $client->type === BookingClientType::Microsite && $property instanceof Property && is_string($token), 404);

        return response()->json($quotes->checkout($property, $token))->header('Cache-Control', 'private, no-store');
    }
}
