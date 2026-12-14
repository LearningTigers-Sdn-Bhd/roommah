<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Portal\CancelPortalReservation;
use App\Actions\Portal\CreatePortalReservation;
use App\Enums\Companies\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Requests\CityLedger\ListFilterRequest;
use App\Http\Requests\Portal\PortalBookingRequest;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Portal\PortalBookings;
use App\Services\Portal\PortalQuote;
use App\Services\Portal\PortalRatePlans;
use App\Services\Reservations\PaymentScheduleCard;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company portal's booking list, new booking page, booking detail and cancel actions. The company is always
 * the link's company, so another company's booking answers 404.
 */
final class PortalBookingController extends Controller
{
    public function index(ListFilterRequest $request, Property $property, PortalBookings $bookings): Response
    {
        $company = $this->company($request);

        return Inertia::render('portal/bookings/index', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'bookings' => $bookings->list($company, $request->filter('search')),
            'canBook' => $company->status === CompanyStatus::Active,
        ]);
    }

    public function create(Request $request, Property $property, PortalRatePlans $ratePlans, PropertyBusinessDate $businessDate): Response
    {
        $company = $this->company($request);

        return Inertia::render('portal/bookings/create', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'ratePlans' => $company->status === CompanyStatus::Active ? $ratePlans->options($company) : [],
            'today' => $businessDate->date($property)->toDateString(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
            'canBook' => $company->status === CompanyStatus::Active,
        ]);
    }

    public function store(
        PortalBookingRequest $request,
        Property $property,
        CreatePortalReservation $createPortalReservation,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $company = $this->company($request);
        $validated = $request->validated();

        $result = $createPortalReservation(
            $actor,
            $property,
            $company,
            $request->arrival(),
            $request->departure(),
            $request->lines(),
            $request->guests(),
            (string) $validated['expected_total'],
            isset($validated['external_reference']) ? (string) $validated['external_reference'] : null,
        );

        if (is_string($result)) {
            return back()->withErrors(['booking' => $this->bookingMessage($result)]);
        }

        if ($result->isRefused()) {
            return back()->withErrors(['booking' => __('This booking cannot be made. Contact the property.')]);
        }

        Toast::success(__('Booking :reference confirmed.', ['reference' => (string) $result->reservation?->reference]));

        return to_route('portal.bookings.show', [
            'property' => $property->code,
            'reservation' => (int) $result->reservation?->id,
        ]);
    }

    public function show(Request $request, Property $property, Reservation $reservation, PortalBookings $bookings, PaymentScheduleCard $paymentSchedule): Response
    {
        $company = $this->company($request);
        $this->assertOwned($reservation, $company, $property);

        return Inertia::render('portal/bookings/show', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'booking' => $bookings->detail($company, $reservation),
            'paymentSchedule' => $paymentSchedule->forReservation($reservation),
        ]);
    }

    public function cancel(
        Request $request,
        Property $property,
        Reservation $reservation,
        CancelPortalReservation $cancelPortalReservation,
    ): RedirectResponse {
        $company = $this->company($request);
        $this->assertOwned($reservation, $company, $property);
        $refusal = $cancelPortalReservation->cancel($request->user(), $property, $company, $reservation);

        if ($refusal !== null) {
            return back()->withErrors(['booking' => $this->cancelMessage($refusal)]);
        }

        Toast::success(__('Booking cancelled.'));

        return back();
    }

    public function requestCancellation(
        Request $request,
        Property $property,
        Reservation $reservation,
        CancelPortalReservation $cancelPortalReservation,
    ): RedirectResponse {
        $company = $this->company($request);
        $this->assertOwned($reservation, $company, $property);
        $refusal = $cancelPortalReservation->request($request->user(), $property, $company, $reservation);

        if ($refusal !== null) {
            return back()->withErrors(['booking' => $this->cancelMessage($refusal)]);
        }

        Toast::success(__('Cancellation requested. The property will reply.'));

        return back();
    }

    private function assertOwned(Reservation $reservation, Company $company, Property $property): void
    {
        abort_unless(
            $reservation->property_id === $property->id && $reservation->company_id === $company->id,
            404,
        );
    }

    private function company(Request $request): Company
    {
        $link = EnsurePortalAccess::link($request);

        if (! $link instanceof CompanyUser) {
            abort(404);
        }

        return $link->company;
    }

    private function bookingMessage(string $refusal): string
    {
        return match ($refusal) {
            PortalQuote::REFUSAL_COMPANY_SUSPENDED => __('Your company cannot book at this property right now. Contact the property.'),
            PortalQuote::REFUSAL_PLAN_NOT_VISIBLE => __('This rate is not available. Pick another rate.'),
            CreatePortalReservation::REFUSAL_PRICE_CHANGED => __('The price changed. Check the new total and confirm again.'),
            PortalQuote::REFUSAL_NOT_AVAILABLE => __('Not available for these dates.'),
            default => __('This booking cannot be made. Contact the property.'),
        };
    }

    private function cancelMessage(string $refusal): string
    {
        return match ($refusal) {
            CancelPortalReservation::REFUSAL_COMPANY_SUSPENDED => __('Your company cannot change this booking right now. Contact the property.'),
            CancelPortalReservation::REFUSAL_CUTOFF_PASSED => __('Free cancellation has ended. Ask the property to cancel instead.'),
            CancelPortalReservation::REFUSAL_ALREADY_REQUESTED => __('You already asked the property to cancel this booking.'),
            default => __('This booking cannot be cancelled. Contact the property.'),
        };
    }
}
