<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\ReservationStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Updates group name, billing mode (MasterPays/MasterPaysAll/EachPays), and collected-tax payer on an open reservation.
 * Refuses billing mode changes while the Master folio holds net payments.
 */
final class UpdateReservationGroup
{
    public function __construct(private SyncRoutingRules $syncRoutingRules) {}

    public function __invoke(
        User $actor,
        Reservation $reservation,
        ?string $groupName,
        BillingMode $billingMode,
        ?CollectedTaxesPayer $collectedTaxesPayer = null,
    ): RoutingSyncResult {
        return DB::transaction(function () use ($actor, $reservation, $groupName, $billingMode, $collectedTaxesPayer): RoutingSyncResult {
            $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);

            if (in_array($locked->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
                throw ActionRefused::because('This reservation is closed, so group settings cannot change.', 'reservation_closed');
            }

            $normalizedName = $groupName === null || trim($groupName) === '' ? null : trim($groupName);
            $effectivePayer = $locked->company_id === null ? null : $collectedTaxesPayer;
            $modeChanged = $locked->billing_mode !== $billingMode;

            if ($modeChanged && $this->masterPaymentsHeld($locked)->isPositive()) {
                throw ActionRefused::because(
                    'The Master folio holds payments. Refund them before changing the billing mode.',
                    'master_has_payments',
                );
            }

            $old = [
                'group_name' => $locked->group_name,
                'billing_mode' => $locked->billing_mode->value,
                'collected_taxes_payer' => $locked->collected_taxes_payer?->value,
            ];

            $locked->group_name = $normalizedName;
            $locked->billing_mode = $billingMode;
            $locked->collected_taxes_payer = $effectivePayer;
            $locked->save();

            $routing = $modeChanged
                ? ($this->syncRoutingRules)($locked)
                : new RoutingSyncResult(null, false, 0, 0);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.group_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'old' => $old,
                    'new' => [
                        'group_name' => $normalizedName,
                        'billing_mode' => $billingMode->value,
                        'collected_taxes_payer' => $effectivePayer?->value,
                    ],
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Reservation group updated');

            return $routing;
        });
    }

    private function masterPaymentsHeld(Reservation $reservation): BigDecimal
    {
        $paid = DB::table('folios')
            ->join('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->join('transaction_codes', 'transaction_codes.id', '=', 'folio_lines.transaction_code_id')
            ->where('folios.property_id', $reservation->property_id)
            ->where('folios.reservation_id', $reservation->id)
            ->where('folios.type', FolioType::Master->value)
            ->where('folios.status', '<>', FolioStatus::Voided->value)
            ->where('folio_lines.kind', TransactionKind::Payment->value)
            ->whereRaw('transaction_codes.system_key is distinct from ?', [SystemTransactionCode::DirectBillPayment->value])
            ->selectRaw('(-coalesce(sum(folio_lines.amount), 0))::numeric(14, 2) as paid')
            ->value('paid');

        return BigDecimal::of((string) ($paid ?? '0.00'));
    }
}
