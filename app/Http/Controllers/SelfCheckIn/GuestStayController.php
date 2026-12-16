<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\OpenStayAccess;
use App\Data\SelfCheckIn\GuestPropertyData;
use App\Data\SelfCheckIn\GuestStayData;
use App\Enums\Reservations\UnitStatus;
use App\Features\AiAssistant;
use App\Features\DoorLocks;
use App\Features\WalkInBooking;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Http\Requests\SelfCheckIn\OpenStayAccessRequest;
use App\Http\Responses\StayAccessRefusal;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Guests\CountryOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final class GuestStayController extends Controller
{
    public function __construct(private readonly CountryOptions $countries, private readonly PropertyToday $today) {}

    public function entry(Property $property): Response
    {
        $walkIn = Feature::for($property)->active(WalkInBooking::class);

        return Inertia::render('self-check-in/entry', [
            ...$this->publicDetails($property),
            'walkIn' => $walkIn,
            'countries' => $walkIn ? $this->countries->options() : [],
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
        $stay = RequireStayAccess::stay($request);

        return Inertia::render('self-check-in/stay', [
            ...$this->publicDetails($property),
            'stay' => GuestStayData::fromUnit($stay),
            'checkedIn' => $stay->status === UnitStatus::CheckedIn,
            'doorLocks' => Feature::for($property)->active(DoorLocks::class),
            'countries' => $this->countries->options(),
        ]);
    }

    /** @return array<string, mixed> */
    private function publicDetails(Property $property): array
    {
        return [
            'property' => GuestPropertyData::fromProperty($property),
            'propertyTimeZone' => $this->today->timeZone($property),
            'currencyDecimals' => CatalogueRules::currencyDecimals($property),
            'aiAssistant' => Feature::for($property)->active(AiAssistant::class),
        ];
    }
}
