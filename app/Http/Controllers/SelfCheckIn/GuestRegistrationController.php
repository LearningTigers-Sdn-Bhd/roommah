<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Actions\SelfCheckIn\UpdateStayRegistration;
use App\Enums\Property\Locale;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStayAccess;
use App\Http\Requests\SelfCheckIn\GuestRegistrationDetailsRequest;
use App\Http\Requests\SelfCheckIn\GuestRegistrationIdentityRequest;
use App\Http\Requests\SelfCheckIn\GuestRegistrationSignRequest;
use App\Http\Responses\ApiError;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\SelfCheckIn\StayRegistration;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestRegistrationController extends Controller
{
    public function __construct(private readonly StayRegistration $registration) {}

    public function show(Request $request, Property $property): JsonResponse
    {
        $locale = $request->query('locale');

        return response()->json($this->registration->show(
            RequireStayAccess::stay($request),
            is_string($locale) ? Locale::tryFrom($locale) : null,
        )->toArray());
    }

    public function details(GuestRegistrationDetailsRequest $request, Property $property, UpdateStayRegistration $update): JsonResponse
    {
        return $this->updated(fn (): ReservationUnit => $update->details($property, RequireStayAccess::grantId($request), $request->validated()));
    }

    public function identity(GuestRegistrationIdentityRequest $request, Property $property, UpdateStayRegistration $update): JsonResponse
    {
        return $this->updated(fn (): ReservationUnit => $update->identity(
            $property,
            RequireStayAccess::grantId($request),
            $request->document(),
            $request->validated('front_scan'),
            $request->validated('back_scan'),
        ));
    }

    public function sign(GuestRegistrationSignRequest $request, Property $property, UpdateStayRegistration $update): JsonResponse
    {
        return $this->updated(fn (): ReservationUnit => $update->sign(
            $property,
            RequireStayAccess::grantId($request),
            Locale::from($request->validated('locale')),
            (int) $request->validated('expected_terms_id'),
            array_values(array_map(intval(...), $request->validated('ticks', []))),
            $request->validated('signature'),
            $request->validated('signer_name'),
            (bool) $request->validated('marketing_consent', false),
        ));
    }

    /** @param Closure(): ReservationUnit $write */
    private function updated(Closure $write): JsonResponse
    {
        try {
            $stay = $write();
        } catch (ActionRefused $refused) {
            return ApiError::response($refused->errorCode, $refused->getMessage(), $refused->status);
        }

        return response()->json($this->registration->show($stay, null)->toArray());
    }
}
