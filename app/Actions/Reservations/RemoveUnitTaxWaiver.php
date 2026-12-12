<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Folio\TaxWaiverResult;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;

/**
 * Removes a tax waiver from a reservation unit so future unposted nights include that tax again.
 */
final class RemoveUnitTaxWaiver
{
    public function __construct(private StaffProperties $staffProperties) {}

    public function __invoke(User $actor, ReservationUnit $unit, int $taxId): TaxWaiverResult
    {
        if (! $this->staffProperties->mayWorkAt($actor, $unit->property_id)) {
            return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_WAIVER_NOT_FOUND);
        }

        return DB::transaction(function () use ($actor, $unit, $taxId): TaxWaiverResult {
            $locked = ReservationUnit::query()
                ->where('property_id', $unit->property_id)
                ->with('reservation')
                ->lockForUpdate()
                ->findOrFail($unit->id);

            $waiver = $locked->taxWaivers()->where('tax_id', $taxId)->first();

            if (! $waiver instanceof ReservationUnitTaxWaiver) {
                return TaxWaiverResult::refused(TaxWaiverResult::REFUSAL_WAIVER_NOT_FOUND);
            }

            $waiver->delete();
            $propertyId = $locked->property_id;

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_tax_waiver_removed')
                ->withProperties([
                    'property_id' => $propertyId,
                    'reservation_unit_id' => $locked->id,
                    'tax_id' => $taxId,
                    'reason' => $waiver->reason->value,
                    'paid_to' => $waiver->paid_to,
                    'reference' => $waiver->reference,
                ])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Unit tax waiver removed');

            return TaxWaiverResult::done();
        });
    }
}
