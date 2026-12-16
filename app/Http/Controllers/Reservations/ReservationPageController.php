<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Data\Reservations\ReservationPageData;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use App\Models\User;
use App\Services\Reservations\Contracts\PackageStayLookup;
use App\Services\Reservations\Contracts\ReservationMeals;
use App\Services\Reservations\PaymentScheduleCard;
use App\Services\Reservations\ReservationActivityFeed;
use App\Services\Reservations\ReservationFormOptions;
use App\Services\Reservations\ReservationGuestRows;
use App\Services\Reservations\ReservationOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves the reservation detail page (units, occupants, nights, remarks, sales person, activity).
 */
final class ReservationPageController extends Controller
{
    public function show(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationOverview $overview,
        ReservationGuestRows $guestRows,
        ReservationActivityFeed $activityFeed,
        PaymentScheduleCard $paymentSchedule,
        ReservationFormOptions $options,
        ReservationMeals $meals,
        PackageStayLookup $packages,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $canViewGuests = $user->can(PermissionEnum::GuestsView->value);
        $canManage = $user->can(PermissionEnum::ReservationsManage->value);

        $relations = [
            'bookingSource:id,name,type',
            'company:id,name',
            'salesPerson:id,name',
            'marketSegment:id,name',
            'creator:id,name',
            'remarks:id,reservation_id,kind,body',
        ];

        if ($canViewGuests) {
            $relations[] = 'booker:id,full_name,email,phone,nationality_code';
        }

        $reservation->load($relations);

        $built = $overview->build($reservation, $canViewGuests);
        $guests = $guestRows->rows($reservation, $built['units'], $canViewGuests);
        $activities = $activityFeed->forReservation($reservation);

        $remarks = [];

        foreach ($reservation->remarks as $remark) {
            /** @var ReservationRemark $remark */
            $remarks[$remark->kind->value] = $remark->body;
        }

        $booker = $canViewGuests && $reservation->booker !== null
            ? [
                'id' => $reservation->booker->id,
                'name' => $reservation->booker->full_name,
                'email' => $reservation->booker->email,
                'phone' => $reservation->booker->phone,
                'nationality_code' => $reservation->booker->nationality_code,
            ]
            : null;

        return Inertia::render('reservations/show', new ReservationPageData(
            id: $reservation->id,
            reference: $reservation->reference,
            shortCode: $reservation->short_code,
            status: $reservation->status->value,
            billingMode: $reservation->billing_mode->value,
            collectedTaxesPayer: $reservation->collected_taxes_payer?->value,
            groupName: $reservation->group_name,
            externalReference: $reservation->external_reference,
            notes: $reservation->notes,
            currency: (string) ($property->settings->currency ?? 'MYR'),
            bookingSource: $reservation->bookingSource !== null ? [
                'id' => $reservation->bookingSource->id,
                'name' => $reservation->bookingSource->name,
                'type' => $reservation->bookingSource->type->value,
            ] : null,
            company: $reservation->company !== null ? [
                'id' => $reservation->company->id,
                'name' => $reservation->company->name,
            ] : null,
            salesPerson: $reservation->salesPerson !== null ? [
                'id' => $reservation->salesPerson->id,
                'name' => $reservation->salesPerson->name,
            ] : null,
            marketSegment: $reservation->marketSegment !== null ? [
                'id' => $reservation->marketSegment->id,
                'name' => $reservation->marketSegment->name,
            ] : null,
            creatorName: $reservation->creator?->name,
            booker: $booker,
            remarks: $remarks,
            staySummary: $built['staySummary'],
            money: $built['money'],
            units: $built['units'],
            guests: $guests,
            activities: $activities,
            permissions: [
                'can_manage' => $canManage,
                'can_change_price' => $user->can(PermissionEnum::ReservationsChangePrice->value),
                'can_view_guests' => $canViewGuests,
                'can_override_restrictions' => $user->can(PermissionEnum::RatesOverrideRestrictions->value),
            ],
            editOptions: $canManage && in_array($reservation->status->value, ReservationStatus::openCases(), true) ? [
                ...$options->addUnit($property),
                'chargeItems' => $options->chargeItems($property),
                'discounts' => $options->roomDiscounts($property),
                'companies' => $options->activeCompanies($property),
            ] : null,
            confirmationLetters: $canManage && $canViewGuests ? $options->confirmationLetters($reservation) : [],
            paymentSchedule: $paymentSchedule->forReservation($reservation),
        ))->with('packageStay', fn () => $packages->isStay($property, $reservation))->with('mealEntitlements', fn () => $meals->forReservation($property, $reservation, $built['staySummary']['first_arrival'], $built['staySummary']['last_departure']));
    }
}
