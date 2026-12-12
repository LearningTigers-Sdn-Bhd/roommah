<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\ReservationStatus;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Links or unlinks an active company on an open reservation and syncs future routing rules.
 * Existing posted folio lines remain untouched.
 */
final class UpdateReservationCompany
{
    public function __construct(private SyncRoutingRules $syncRoutingRules) {}

    public function __invoke(
        User $actor,
        Reservation $reservation,
        ?int $companyId,
        ?CollectedTaxesPayer $collectedTaxesPayer = null,
    ): RoutingSyncResult {
        return DB::transaction(function () use ($actor, $reservation, $companyId, $collectedTaxesPayer): RoutingSyncResult {
            $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);

            if (in_array($locked->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
                throw ActionRefused::because('This reservation is closed, so its company cannot change.', 'reservation_closed');
            }

            if ($companyId !== null) {
                $activeCompany = Company::query()
                    ->where('property_id', $locked->property_id)
                    ->where('status', CompanyStatus::Active)
                    ->whereKey($companyId)
                    ->exists();

                if (! $activeCompany) {
                    throw ActionRefused::because('This company is not available. Pick an active company.', 'company_not_available');
                }
            }

            $previousCompanyId = $locked->company_id;
            $locked->company_id = $companyId;
            $locked->collected_taxes_payer = $companyId === null ? null : $collectedTaxesPayer;
            $locked->save();

            $routing = ($this->syncRoutingRules)($locked);

            if ($routing->masterFolio !== null && $routing->masterFolio->payer_company_id !== $companyId) {
                $routing->masterFolio->payer_company_id = $companyId;
                $routing->masterFolio->save();
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.company_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'previous_company_id' => $previousCompanyId,
                    'company_id' => $companyId,
                    'collected_taxes_payer' => $locked->collected_taxes_payer?->value,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Reservation company updated');

            return $routing;
        });
    }
}
