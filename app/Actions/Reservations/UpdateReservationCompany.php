<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\Contracts\ReservationInvoiceLookup;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Reservations\ReservationCreditGuard;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Links or unlinks an active company on an open reservation and syncs future routing rules. Refused while the
 * Master folio holds money or a live invoice, or while a live unit uses a rate the new company cannot use.
 */
final class UpdateReservationCompany
{
    public function __construct(
        private SyncRoutingRules $syncRoutingRules,
        private CompanyRateAccess $companyRateAccess,
        private ReservationCreditGuard $creditGuard,
        private ReservationInvoiceLookup $invoiceLookup,
        private SetReservationPaymentSchedule $paymentSchedule,
    ) {}

    public function __invoke(
        User $actor,
        Reservation $reservation,
        ?int $companyId,
        ?CollectedTaxesPayer $collectedTaxesPayer = null,
        ?string $creditOverrideReason = null,
    ): RoutingSyncResult {
        return DB::transaction(function () use ($actor, $reservation, $companyId, $collectedTaxesPayer, $creditOverrideReason): RoutingSyncResult {
            $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);

            if (in_array($locked->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
                throw ActionRefused::because('This reservation is closed, so its company cannot change.', 'reservation_closed');
            }

            if ($locked->company_id === $companyId) {
                return ($this->syncRoutingRules)($locked);
            }

            $company = null;

            if ($companyId !== null) {
                $company = Company::query()
                    ->where('property_id', $locked->property_id)
                    ->where('status', CompanyStatus::Active)
                    ->find($companyId);

                if (! $company instanceof Company) {
                    throw ActionRefused::because('This company is not available. Pick an active company.', 'company_not_available');
                }
            }

            $this->assertMayLeave($locked, $company);

            $previousCompanyId = $locked->company_id;
            $locked->company_id = $companyId;
            $locked->collected_taxes_payer = $companyId === null ? null : $collectedTaxesPayer;
            $locked->save();

            $routing = ($this->syncRoutingRules)($locked);

            if ($routing->masterFolio !== null && $routing->masterFolio->payer_company_id !== $companyId) {
                $routing->masterFolio->payer_company_id = $companyId;
                $routing->masterFolio->save();
            }

            if ($company instanceof Company) {
                $refusal = $this->creditGuard->check($actor, $locked, $company, $creditOverrideReason, 'reservation_company_changed');

                if ($refusal !== null) {
                    throw ActionRefused::because(
                        'This change would take the company over its credit limit.',
                        $refusal,
                    );
                }

                ($this->paymentSchedule)($locked);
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

    /**
     * Money or an issued invoice on the Master folio belongs to the old company, also when the company is cleared.
     */
    private function assertMayLeave(Reservation $reservation, ?Company $company): void
    {
        $master = $this->masterFolio($reservation);

        if ($master instanceof Folio && $this->masterHasPayments($master)) {
            throw ActionRefused::because('Refund the payments on the Master folio first, then change the company.', 'master_has_payments');
        }

        if ($this->invoiceLookup->hasLiveInvoice($reservation->property_id, $reservation->id)) {
            throw ActionRefused::because('Void the issued invoice first, then change the company.', 'master_has_ar_invoice');
        }

        if ($this->companyPlanConflict($reservation, $company?->id)) {
            throw ActionRefused::because('Units use plans only the old company can book.', 'company_plan_conflict');
        }
    }

    private function masterFolio(Reservation $reservation): ?Folio
    {
        return Folio::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Master->value)
            ->where('status', '<>', FolioStatus::Voided->value)
            ->oldest('id')
            ->first();
    }

    /**
     * The net of completed payments and their refunds is above 0.
     */
    private function masterHasPayments(Folio $master): bool
    {
        $net = Payment::query()
            ->where('property_id', $master->property_id)
            ->where('folio_id', $master->id)
            ->where('status', PaymentStatus::Completed->value)
            ->selectRaw('COALESCE(SUM(CASE WHEN refund_of_id IS NULL THEN amount ELSE -amount END), 0)::numeric(14, 2) AS net')
            ->value('net');

        return BigDecimal::of((string) $net)->isPositive();
    }

    private function companyPlanConflict(Reservation $reservation, ?int $companyId): bool
    {
        $plans = ReservationUnit::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->with('ratePlan')
            ->get()
            ->pluck('ratePlan')
            ->filter()
            ->unique('id');

        foreach ($plans as $plan) {
            if (! $this->companyRateAccess->usableBy($plan, $companyId)) {
                return true;
            }
        }

        return false;
    }
}
