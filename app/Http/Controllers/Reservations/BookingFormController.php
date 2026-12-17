<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\CreateBooking;
use App\Data\Reservations\BookingFormData;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\BookingInputMapper;
use App\Http\Requests\Reservations\StoreBookingRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Guests\CountryOptions;
use App\Services\Reservations\BookingErrorKeys;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\MarketSegments;
use App\Services\Reservations\ReservationFormOptions;
use App\Services\Reservations\SalesPeople;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves the booking form and creates multi-unit reservations.
 */
final class BookingFormController extends Controller
{
    public function create(
        Request $request,
        Property $property,
        ReservationFormOptions $options,
        CurrentBusinessDate $businessDate,
        PropertyToday $today,
        BookingSourceOptions $sourceOptions,
        SalesPeople $salesPeople,
        MarketSegments $marketSegments,
        CountryOptions $countries,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $todayDate = $businessDate->date($property) ?? $today->date($property);
        $canManageGuests = $user->can(PermissionEnum::GuestsManage->value);
        $walkIn = $request->boolean('walk_in');
        abort_if($walkIn && ! $user->can(PermissionEnum::FrontDeskCheckIn->value), 403);
        $companies = $walkIn ? [] : $options->activeCompanies($property);

        return Inertia::render('reservations/create', BookingFormData::from([
            'today' => $todayDate->toDateString(),
            'checkInTime' => substr((string) ($property->settings->check_in_time ?? '15:00'), 0, 5),
            'checkOutTime' => substr((string) ($property->settings->check_out_time ?? '11:00'), 0, 5),
            'currency' => (string) ($property->settings->currency ?? 'MYR'),
            'sources' => $sourceOptions->forBooking($property, walkIn: $walkIn, canUseCompany: $companies !== []),
            'addUnitOptions' => $options->addUnit($property),
            'chargeItems' => $options->chargeItems($property),
            'discounts' => $options->roomDiscounts($property),
            'billingModes' => BillingMode::options(),
            'collectedTaxesPayers' => CollectedTaxesPayer::options(),
            'companies' => $companies,
            'salesPeople' => $salesPeople->options($property),
            'marketSegments' => $marketSegments->options($property),
            'canChangePrice' => $user->can(PermissionEnum::ReservationsChangePrice->value),
            'canOverrideRestrictions' => $user->can(PermissionEnum::RatesOverrideRestrictions->value),
            'canManageGuests' => $canManageGuests,
            'canAddIdentity' => $canManageGuests && $user->can(PermissionEnum::GuestsViewDocuments->value),
            'countries' => $canManageGuests ? $countries->options() : [],
            'defaultNationalityCode' => $property->country_code ?? 'MY',
        ]));
    }

    public function store(
        StoreBookingRequest $request,
        Property $property,
        BookingInputMapper $mapper,
        CreateBooking $createBooking,
        BookingErrorKeys $errorKeys,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $result = $createBooking($user, $property, $request->toBookingData($mapper));

        if ($result->isRefused()) {
            return back(fallback: route('reservations.new', ['property' => $property]))->withErrors(
                $errorKeys->errors(
                    $result,
                    $request->unitsPerLine($mapper),
                    $user->can(PermissionEnum::RatesOverrideRestrictions->value),
                ),
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Reservation :reference created.', ['reference' => $result->reservation->reference]),
        ]);

        return to_route('reservations.show', ['property' => $property, 'reservation' => $result->reservation]);
    }
}
