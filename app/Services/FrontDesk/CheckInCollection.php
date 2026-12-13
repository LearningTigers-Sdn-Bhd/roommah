<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\Folio\FolioRowData;
use App\Data\FrontDesk\CheckInCollectionData;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reservations\BillingMode;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Services\Catalogues\CheckInTaxRule;
use App\Services\Folio\CollectedTaxPayer;
use App\Services\Folio\FolioRouter;
use App\Services\Reservations\ScheduledFolioRows;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Calculates server-side check-in collection offers (flagged desk taxes, security deposit, and bill charges).
 */
final class CheckInCollection
{
    public function __construct(
        private ScheduledFolioRows $scheduledRows,
        private FolioRouter $folioRouter,
        private CollectedTaxPayer $collectedTaxPayer,
        private CheckInTaxRule $checkInTaxRule,
        private CheckInChargeSummary $chargeSummary,
    ) {}

    public function for(ReservationUnit $unit): CheckInCollectionData
    {
        $reservation = $unit->reservation()->with('booker')->firstOrFail();

        return $this->forUnits($reservation, [$unit])[$unit->id];
    }

    /**
     * @param  iterable<ReservationUnit>  $units
     * @return array<int, CheckInCollectionData>
     */
    public function forUnits(Reservation $reservation, iterable $units): array
    {
        $property = $reservation->property()->with('settings')->firstOrFail();
        $flagged = $this->checkInTaxRule->flaggedTaxes($property);
        $projection = $this->scheduledRows->forReservation($property, $reservation, []);
        $offers = [];

        foreach ($units as $unit) {
            $offers[$unit->id] = $this->build($unit, $reservation, $property, $flagged, $projection->blocks);
        }

        return $offers;
    }

    /**
     * @param  Collection<int, Tax>  $flagged
     * @param  list<array{target: int|null, unit: int, date: string, code: TransactionCode, follows?: TransactionCode|null, rows: list<FolioRowData>, guestTax?: true}>  $allBlocks
     */
    private function build(
        ReservationUnit $unit,
        Reservation $reservation,
        Property $property,
        Collection $flagged,
        array $allBlocks,
    ): CheckInCollectionData {
        $master = $this->folioRouter->roomChargesMasterFolio($unit);
        $hidden = $master !== null && $this->collectedTaxPayer->guestTaxIds($unit, $master) === [];
        $blocks = array_values(array_filter($allBlocks, static fn (array $block): bool => $block['unit'] === $unit->id));
        [$taxes, $total] = $this->buildTaxes($unit, $flagged, $blocks, $master, $hidden);

        $bill = $this->sumBlocks($blocks, false);
        $paid = BigDecimal::min($bill, BigDecimal::max(BigDecimal::zero(), $this->paidOnUnitFolio($unit, $master)));
        $unitFolio = $this->folioRouter->unitFolio($unit);
        $charges = $this->chargeSummary->summarize($property->id, $blocks, $unitFolio?->id);

        $unitTotal = array_reduce(
            array_filter($charges, static fn (array $charge): bool => $charge['folio'] === 'unit'),
            static fn (BigDecimal $sum, array $charge): BigDecimal => $sum->plus($charge['amount']),
            BigDecimal::zero(),
        );
        $paidOnUnit = $unitFolio === null ? BigDecimal::zero() : $this->paidOn($unitFolio);
        $chargesPaid = BigDecimal::min($unitTotal, BigDecimal::max(BigDecimal::zero(), $paidOnUnit->minus($this->sumBlocks($blocks, true))));
        $masterPaid = $master === null ? BigDecimal::zero() : BigDecimal::max(BigDecimal::zero(), $this->paidOn($master));
        $masterOwed = $master === null ? null : $this->stillOwed($master, $allBlocks);

        return new CheckInCollectionData(
            taxes: $taxes,
            taxesTotal: (string) $total->toScale(2),
            taxesHidden: $hidden,
            deposit: $this->deposit($unit, (string) ($property->settings->security_deposit_amount ?? '0.00')),
            billTotal: (string) $bill->minus($paid)->toScale(2),
            billHidden: $reservation->company_id !== null && $reservation->billing_mode !== BillingMode::EachPays,
            billPaid: (string) $paid->toScale(2),
            charges: $charges,
            chargesPaid: (string) $chargesPaid->toScale(2),
            masterOwed: $masterOwed === null ? null : (string) $masterOwed->toScale(2),
            masterPaid: (string) $masterPaid->toScale(2),
        );
    }

    /**
     * @param  Collection<int, Tax>  $flagged
     * @param  list<array{rows: list<FolioRowData>}>  $blocks
     * @return array{0: list<array{taxId: int, name: string, amount: string, exempt: bool, waivedBy: string|null, chargedTo: string|null, payableOnMaster: bool, waivable: bool}>, 1: BigDecimal}
     */
    private function buildTaxes(ReservationUnit $unit, Collection $flagged, array $blocks, ?Folio $master, bool $hidden): array
    {
        if ($flagged->isEmpty()) {
            return [[], BigDecimal::zero()];
        }

        $flaggedIds = array_values(array_map(intval(...), $flagged->pluck('id')->all()));
        $sums = $this->taxSums($blocks, $flaggedIds);
        $waivers = $unit->loadMissing('taxWaivers')->taxWaivers->keyBy('tax_id');
        $chargedTo = $hidden ? $this->chargedTo($master) : null;
        $payableOnMaster = $hidden && $master?->loadMissing('payerCompany')->payerCompany === null;
        $taxes = [];
        $total = BigDecimal::zero();

        foreach ($flagged as $tax) {
            $amount = $sums[$tax->id] ?? BigDecimal::zero();
            $waiver = $waivers->get($tax->id);

            if ($waiver instanceof ReservationUnitTaxWaiver) {
                $taxes[] = [
                    'taxId' => $tax->id,
                    'name' => $tax->name,
                    'amount' => '0.00',
                    'exempt' => false,
                    'waivedBy' => $waiver->reason->needsPaidTo() ? __('Paid by :payer', ['payer' => $waiver->paid_to]) : __('Paid by guest'),
                    'chargedTo' => null,
                    'payableOnMaster' => false,
                    'waivable' => false,
                ];

                continue;
            }

            if ($amount->isZero() && ! $tax->foreign_guests_only) {
                continue;
            }

            if (! $hidden) {
                $total = $total->plus($amount);
            }

            $taxes[] = [
                'taxId' => $tax->id,
                'name' => $tax->name,
                'amount' => (string) $amount->toScale(2),
                'exempt' => $amount->isZero(),
                'waivedBy' => null,
                'chargedTo' => $amount->isZero() ? null : $chargedTo,
                'payableOnMaster' => $payableOnMaster && ! $amount->isZero(),
                'waivable' => $tax->can_be_waived && ! $amount->isZero(),
            ];
        }

        return [$taxes, $total];
    }

    private function chargedTo(?Folio $master): string
    {
        $company = $master?->loadMissing('payerCompany')->payerCompany;

        return $company === null ? __('On the master folio') : __('Billed to :company', ['company' => $company->name]);
    }

    /**
     * @param  list<array{rows: list<FolioRowData>}>  $blocks
     * @param  list<int>  $taxIds
     * @return array<int, BigDecimal>
     */
    private function taxSums(array $blocks, array $taxIds): array
    {
        $sums = [];

        foreach ($blocks as $block) {
            foreach ($block['rows'] as $row) {
                $taxId = $this->checkInTaxRule->deskTaxId($row->key, $taxIds);

                if ($taxId !== null) {
                    $sums[$taxId] = ($sums[$taxId] ?? BigDecimal::zero())->plus($row->amount);
                }
            }
        }

        return $sums;
    }

    /**
     * @param  list<array{rows: list<FolioRowData>, guestTax?: true}>  $blocks
     */
    private function sumBlocks(array $blocks, bool $guestTaxOnly): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($blocks as $block) {
            if ($guestTaxOnly && ! ($block['guestTax'] ?? false)) {
                continue;
            }

            foreach ($block['rows'] as $row) {
                $total = $total->plus($row->amount);
            }
        }

        return $total;
    }

    /**
     * @param  list<array{target: int|null, rows: list<FolioRowData>}>  $blocks
     */
    private function stillOwed(Folio $folio, array $blocks): BigDecimal
    {
        $owed = BigDecimal::of((string) FolioLine::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->sum('amount'));

        foreach ($blocks as $block) {
            if ($block['target'] === $folio->id) {
                foreach ($block['rows'] as $row) {
                    $owed = $owed->plus($row->amount);
                }
            }
        }

        return BigDecimal::max(BigDecimal::zero(), $owed);
    }

    private function paidOn(Folio $folio): BigDecimal
    {
        $paid = BigDecimal::zero();

        $payments = Payment::query()
            ->where('property_id', $folio->property_id)
            ->where('folio_id', $folio->id)
            ->where('status', PaymentStatus::Completed->value)
            ->where('purpose', '!=', PaymentPurpose::SecurityDeposit->value)
            ->get(['amount', 'refund_of_id']);

        foreach ($payments as $payment) {
            $paid = $payment->refund_of_id === null ? $paid->plus((string) $payment->amount) : $paid->minus((string) $payment->amount);
        }

        return $paid;
    }

    private function paidOnUnitFolio(ReservationUnit $unit, ?Folio $master): BigDecimal
    {
        $folio = $master === null ? $this->folioRouter->unitFolio($unit) : null;

        return $folio === null ? BigDecimal::zero() : $this->paidOn($folio);
    }

    private function deposit(ReservationUnit $unit, string $amount): ?string
    {
        if ($amount === '' || BigDecimal::of($amount)->isLessThanOrEqualTo(0)) {
            return null;
        }

        $held = Payment::query()
            ->where('property_id', $unit->property_id)
            ->whereHas('folio', static fn ($folios) => $folios
                ->where('property_id', $unit->property_id)
                ->where('reservation_unit_id', $unit->id)
                ->where('type', FolioType::Unit->value))
            ->whereNull('refund_of_id')
            ->where('purpose', PaymentPurpose::SecurityDeposit->value)
            ->where('status', PaymentStatus::Completed->value)
            ->exists();

        return $held ? null : (string) BigDecimal::of($amount)->toScale(2);
    }
}
