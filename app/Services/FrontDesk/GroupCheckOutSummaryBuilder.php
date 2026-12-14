<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\GroupCheckOutMasterData;
use App\Data\FrontDesk\GroupCheckOutOpenFolioData;
use App\Data\FrontDesk\GroupCheckOutRow;
use App\Data\FrontDesk\GroupCheckOutRowData;
use App\Data\FrontDesk\GroupCheckOutSummaryData;
use App\Data\FrontDesk\OnePaymentData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Folio\Contracts\CityLedgerSettlement;
use App\Services\Folio\FolioBalance;
use Brick\Math\BigDecimal;

/**
 * Computes group check-out summary totals, open Master/ThirdParty folios, and active payment methods.
 */
final class GroupCheckOutSummaryBuilder
{
    public function __construct(
        private CheckOutSettlement $checkOutSettlement,
        private FolioBalance $folioBalance,
        private CityLedgerSettlement $cityLedgerSettlement,
    ) {}

    public function openMaster(Reservation $reservation): ?Folio
    {
        return Folio::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Master->value)
            ->where('status', FolioStatus::Open->value)
            ->oldest('id')
            ->first();
    }

    public function masterData(Folio $master, Reservation $reservation): GroupCheckOutMasterData
    {
        $company = $master->payer_company_id === null
            ? null
            : Company::query()->where('property_id', $master->property_id)->find($master->payer_company_id);

        return new GroupCheckOutMasterData(
            folioId: $master->id,
            label: $master->number,
            balance: $this->folioBalance->forFolio($master),
            payerLabel: $company->name ?? $reservation->group_name ?? $master->number,
            companyName: $company?->name,
            canSettleToCityLedger: $this->cityLedgerSettlement->canSettle($master),
        );
    }

    /**
     * @return list<GroupCheckOutOpenFolioData>
     */
    public function openFolios(Reservation $reservation, User $user): array
    {
        $canRecord = $user->can(PermissionEnum::PaymentRecord->value);

        return array_values(Folio::query()
            ->where('property_id', $reservation->property_id)
            ->where('reservation_id', $reservation->id)
            ->whereIn('type', [FolioType::Master->value, FolioType::ThirdParty->value])
            ->where('status', FolioStatus::Open->value)
            ->with('payerCompany')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (Folio $folio): int => $folio->type === FolioType::Master ? 0 : 1)
            ->map(function (Folio $folio) use ($canRecord): ?GroupCheckOutOpenFolioData {
                $balance = $this->checkOutSettlement->settledBalance($folio);

                if ($balance->isZero()) {
                    return null;
                }

                return new GroupCheckOutOpenFolioData(
                    folioId: $folio->id,
                    type: $folio->type->value,
                    label: $folio->number,
                    balance: (string) $balance->toScale(2),
                    companyName: $folio->payerCompany?->name,
                    canRecordPayment: $canRecord,
                );
            })
            ->filter()
            ->all());
    }

    /**
     * @param  list<GroupCheckOutRowData>  $rows
     * @param  list<GroupCheckOutRow>|null  $choices
     */
    public function summarize(
        array $rows,
        ?array $choices,
        ?OnePaymentData $onePayment,
        ?GroupCheckOutMasterData $master,
    ): GroupCheckOutSummaryData {
        $byUnit = $choices === null ? null : collect($choices)->keyBy('unitId');
        $collect = BigDecimal::zero();
        $refund = BigDecimal::zero();
        $move = BigDecimal::zero();
        $pool = BigDecimal::zero();
        $out = 0;
        $settled = 0;

        foreach ($rows as $row) {
            if (! $row->selectable) {
                continue;
            }

            $given = $byUnit?->get($row->unitId);
            $picked = $byUnit === null ? $row->ticked : $given !== null;

            if (! $picked) {
                continue;
            }

            $choice = $byUnit === null
                ? $row->defaultChoice
                : match (true) {
                    $given->addToMaster => 'move',
                    $given->collect !== null => 'collect',
                    $given->refundAmount !== null => 'refund',
                    default => null,
                };

            if ($row->status === UnitStatus::CheckedIn->value) {
                $out++;
            } elseif ($choice !== null) {
                $settled++;
            }

            if ($choice === 'move') {
                $move = $move->plus($row->moveAmount);
                $refund = $refund->plus($row->refundOnMove);
            } elseif ($choice === 'collect') {
                if ($onePayment === null) {
                    $collect = $collect->plus($given !== null && $given->collect !== null ? $given->collect->amount : $row->collectAmount);
                } else {
                    $pool = $pool->plus($row->moveAmount);
                    $refund = $refund->plus($row->refundOnMove);
                }
            } elseif ($choice === 'refund') {
                $refund = $refund->plus($given !== null && $given->refundAmount !== null ? $given->refundAmount : $row->refundAmount);
            }
        }

        if ($onePayment !== null) {
            $collect = $collect->plus($pool);
        }

        return new GroupCheckOutSummaryData(
            collectTotal: (string) $collect->toScale(2),
            refundTotal: (string) $refund->toScale(2),
            moveTotal: (string) $move->toScale(2),
            checkOutCount: $out,
            settleCount: $settled,
            projectedMasterBalance: $master === null ? null : (string) BigDecimal::of($master->balance)->plus($move)->toScale(2),
            onePaymentTotal: $onePayment === null ? null : (string) $pool->toScale(2),
        );
    }

    /**
     * @return array{data: list<array{id: int, name: string, type: string, requires_reference: bool}>, first: int|null}
     */
    public function paymentMethods(int $propertyId): array
    {
        $data = array_values(PaymentMethod::query()
            ->where('property_id', $propertyId)
            ->active()
            ->whereNotIn('type', [PaymentMethodType::OtaCollected->value, PaymentMethodType::DirectBill->value, PaymentMethodType::Online->value])
            ->ordered()
            ->get()
            ->map(static fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'name' => $method->name,
                'type' => $method->type->value,
                'requires_reference' => $method->requires_reference,
            ])
            ->all());

        return ['data' => $data, 'first' => $data[0]['id'] ?? null];
    }
}
