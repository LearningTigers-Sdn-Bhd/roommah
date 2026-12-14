<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Actions\FrontDesk\CancelUnits;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Portal\PortalCancelMode;
use App\Enums\Reservations\UnitStatus;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Portal\PortalBookingRules;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a whole booking free on or before the company's cut-off, or records one cancellation request after it.
 * A suspended company may do neither. Staff decide any charge on a request.
 */
final class CancelPortalReservation
{
    public const string REFUSAL_NOT_OPEN = 'reservation_not_open';

    public const string REFUSAL_CUTOFF_PASSED = 'cutoff_passed';

    public const string REFUSAL_COMPANY_SUSPENDED = 'company_suspended';

    public const string REFUSAL_ALREADY_REQUESTED = 'already_requested';

    public function __construct(
        private PortalBookingRules $rules,
        private CancelUnits $cancelUnits,
    ) {}

    public function cancel(User $actor, Property $property, Company $company, Reservation $reservation): ?string
    {
        return DB::transaction(function () use ($actor, $property, $company, $reservation): ?string {
            $company = Company::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($company->id);
            if ($company->status !== CompanyStatus::Active) {
                return self::REFUSAL_COMPANY_SUSPENDED;
            }

            // Units first, the lock order of CancelUnits.
            $unitIds = $reservation->units()->orderBy('id')->lockForUpdate()->get(['id', 'status'])
                ->where('status', UnitStatus::Confirmed)->modelKeys();
            $reservation = $this->lockedBooking($property, $company, $reservation);
            $mode = $this->rules->cancelMode($reservation, $company, $this->rules->today($property));

            if ($mode !== PortalCancelMode::Free) {
                return $mode === PortalCancelMode::Closed ? self::REFUSAL_NOT_OPEN : self::REFUSAL_CUTOFF_PASSED;
            }

            $result = ($this->cancelUnits)(
                $actor,
                $reservation,
                array_values(array_map(intval(...), $unitIds)),
                doNotCharge: true,
                reason: __('Cancelled by the company in the portal'),
                removeAddOns: true,
            );

            return $result->isRefused() ? self::REFUSAL_NOT_OPEN : null;
        });
    }

    public function request(User $actor, Property $property, Company $company, Reservation $reservation): ?string
    {
        return DB::transaction(function () use ($actor, $property, $company, $reservation): ?string {
            $company = Company::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($company->id);
            if ($company->status !== CompanyStatus::Active) {
                return self::REFUSAL_COMPANY_SUSPENDED;
            }

            $locked = $this->lockedBooking($property, $company, $reservation);
            if ($this->rules->cancelMode($locked, $company, $this->rules->today($property)) === PortalCancelMode::Closed) {
                return self::REFUSAL_NOT_OPEN;
            }

            if ($locked->cancellation_requested_at !== null && $locked->cancellation_resolved_at === null) {
                return self::REFUSAL_ALREADY_REQUESTED;
            }

            $locked->forceFill([
                'cancellation_requested_at' => now(),
                'cancellation_requested_by' => $actor->id,
                'cancellation_resolved_at' => null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.cancellation_requested')
                ->withProperties(['property_id' => $locked->property_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Cancellation requested');

            return null;
        });
    }

    private function lockedBooking(Property $property, Company $company, Reservation $reservation): Reservation
    {
        return Reservation::query()
            ->where('property_id', $property->id)
            ->where('company_id', $company->id)
            ->with('units')
            ->lockForUpdate()
            ->findOrFail($reservation->id);
    }
}
