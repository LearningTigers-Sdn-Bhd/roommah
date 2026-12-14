<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\OpenStayAccess;
use App\Data\SelfCheckIn\GuestPropertyData;
use App\Data\SelfCheckIn\GuestStayData;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\SelfCheckIn\OpenStayAccessRequest;
use App\Http\Responses\StayAccessRefusal;
use App\Models\Property\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GuestStayController extends Controller
{
    public function entry(Property $property): Response
    {
        return Inertia::render('self-check-in/entry', [
            'property' => GuestPropertyData::fromProperty($property),
        ]);
    }

    public function access(OpenStayAccessRequest $request, Property $property, OpenStayAccess $open): JsonResponse|RedirectResponse
    {
        /** @var array{token?: string, short_code?: string, email?: string} $credentials */
        $credentials = $request->validated();
        $grant = $open($property, $credentials['short_code'] ?? null, $credentials['email'] ?? null, $credentials['token'] ?? null);
        if ($grant === null) {
            return StayAccessRefusal::response();
        }

        $session = $request->session();
        $session->regenerate(true);
        $session->put(RequireStayAccess::sessionKey($property), $grant->id);

        $stayUrl = route('self-check-in.stay', $property);

        return $request->expectsJson()
            ? response()->json(['redirect' => $stayUrl])
            : redirect()->to($stayUrl, 303);
    }

    public function stay(Request $request, Property $property): Response
    {
        return Inertia::render('self-check-in/stay', [
            'property' => GuestPropertyData::fromProperty($property),
            'stay' => GuestStayData::fromUnit(RequireStayAccess::stay($request)),
        ]);
    }
}
