<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Folio\ManualBatchResult;
use App\Actions\Folio\PostingResult;
use App\Actions\Payments\PaymentResult;
use App\Data\Reservations\ManualRowData;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\TransactionKind;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Folio\ManualRowType;
use App\Enums\Payments\PaymentPurpose;
use App\Enums\Payments\PaymentStatus;
use App\Models\Catalogues\ChargeItem;
use App\Models\Folio\Folio;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\ServiceDateRange;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Payments\OnlineRefundLedger;
use App\Services\Payments\PaymentQuote;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Validates and calculates each draft row of a manual folio batch using the exact same rules
 * as PostCharge, RecordPayment, and RefundPayment.
 */
final class ManualFolioPreviewLines
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private ServiceDateRange $serviceDateRange,
        private AvailablePaymentMethod $availablePaymentMethod,
        private PaymentQuote $paymentQuote,
        private FolioRouter $folioRouter,
        private StayLedgerRepository $stays,
        private OnlineRefundLedger $onlineRefundLedger,
    ) {}

    /**
     * @param  Collection<int, Folio>  $folios
     * @param  list<ManualRowData>  $rows
     * @return list<array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}>
     */
    public function evaluate(
        Property $property,
        Reservation $reservation,
        CarbonImmutable $businessDate,
        Collection $folios,
        array $rows,
    ): array {
        $currency = $property->settings->currency ?? 'MYR';
        $nationality = $this->stays->bookerNationalityCode($reservation->id);
        $results = [];

        foreach ($rows as $row) {
            $folio = $folios->get($row->folioId);

            if (! $folio instanceof Folio || $folio->status !== FolioStatus::Open) {
                $results[] = $this->refusedRow($row, PostingResult::REFUSAL_FOLIO_NOT_OPEN);

                continue;
            }

            if (! $this->serviceDateRange->allows($property, $reservation, $businessDate, $row->serviceDate)) {
                $results[] = $this->refusedRow($row, PostingResult::REFUSAL_SERVICE_DATE_INVALID);

                continue;
            }

            $results[] = match ($row->type) {
                ManualRowType::Charge => $this->chargeRow($property, $reservation, $folio, $row, $currency),
                ManualRowType::Payment => $this->paymentRow($property, $reservation, $folio, $row, $nationality),
                ManualRowType::Refund => $this->refundRow($property, $folio, $row, $currency),
            };
        }

        return $results;
    }

    /**
     * @return array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}
     */
    private function chargeRow(Property $property, Reservation $reservation, Folio $folio, ManualRowData $row, string $currency): array
    {
        $unitId = $folio->type === FolioType::Unit ? $folio->reservation_unit_id : $row->unitId;

        if ($unitId === null) {
            return $this->refusedRow($row, ManualBatchResult::REFUSAL_UNIT_REQUIRED);
        }

        $unit = ReservationUnit::query()->where('property_id', $property->id)->where('reservation_id', $reservation->id)->find($unitId);

        if ($unit === null || (! $unit->unitIsCheckedIn() && ! $unit->unitIsCheckedOut())) {
            return $this->refusedRow($row, PostingResult::REFUSAL_UNIT_NOT_POSTABLE);
        }

        if ($row->quantity < 1 || $row->quantity > 999) {
            return $this->refusedRow($row, PostingResult::REFUSAL_QUANTITY_INVALID);
        }

        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $row->amount) !== 1 || ! BigDecimal::of($row->amount)->isPositive()) {
            return $this->refusedRow($row, PostingResult::REFUSAL_AMOUNT_INVALID);
        }

        $item = ChargeItem::query()->where('property_id', $property->id)->where('active', true)->with('transactionCode')->find($row->chargeItemId);

        if ($item === null || $item->transactionCode->kind !== TransactionKind::Charge) {
            return $this->refusedRow($row, PostingResult::REFUSAL_CHARGE_NOT_FOUND);
        }

        $unitAmount = Money::of($row->amount, $currency);

        if (! $item->allow_override && ($item->default_amount === null || ! $unitAmount->isEqualTo(Money::of($item->default_amount, $currency)))) {
            return $this->refusedRow($row, PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED);
        }

        $entered = $unitAmount->multipliedBy($row->quantity);
        $nat = $this->stays->nationalityForUnit($unit);

        if ($row->taxIds === null) {
            $tax = $this->taxCalculator->calculate($property, $item->transactionCode, $entered, (string) $row->quantity, $nat);
        } else {
            $uniqueIds = array_values(array_unique($row->taxIds));
            $chosen = $property->taxes()->whereKey($uniqueIds)->get();

            if ($chosen->count() !== count($uniqueIds)) {
                return $this->refusedRow($row, PostingResult::REFUSAL_TAX_NOT_AVAILABLE);
            }

            $tax = $this->taxCalculator->calculateWithTaxes($property, $chosen, $entered, (string) $row->quantity, $nat);
        }

        if (! $tax->isCalculated() || $tax->grossAmount === null) {
            return $this->refusedRow($row, (string) ($tax->refusalReason ?? PostingResult::REFUSAL_TAX_NOT_AVAILABLE));
        }

        return [
            'key' => $row->key,
            'type' => $row->type->value,
            'folio_id' => $folio->id,
            'net_effect' => (string) $tax->grossAmount->getAmount(),
            'taxes' => array_map(static fn ($c): array => ['name' => $c->name, 'amount' => (string) $c->amount->getAmount()], $tax->taxes),
            'refusal' => null,
        ];
    }

    /**
     * @return array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}
     */
    private function paymentRow(Property $property, Reservation $reservation, Folio $folio, ManualRowData $row, ?string $nationality): array
    {
        $purpose = $row->purpose ?? PaymentPurpose::Settlement;

        if ($purpose === PaymentPurpose::SecurityDeposit && $folio->type !== FolioType::Unit) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY);
        }

        if ($folio->type === FolioType::ThirdParty && $purpose !== PaymentPurpose::Settlement) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_PURPOSE_NOT_OFFERED);
        }

        if ($purpose === PaymentPurpose::Advance && $folio->type === FolioType::Unit && $folio->reservation_unit_id !== null) {
            $unit = $this->stays->findUnitForReservation($reservation->id, $folio->reservation_unit_id);

            if ($unit !== null && $this->folioRouter->roomChargesGoToMaster($unit)) {
                return $this->refusedRow($row, PaymentResult::REFUSAL_ADVANCE_ON_MASTER);
            }
        }

        $method = $this->availablePaymentMethod->findFor($property, (int) $row->paymentMethodId, allowOtaCollected: true);

        if ($method === null) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
        }

        $quote = $this->paymentQuote->quoteFor($property, $nationality, $method, $row->amount);

        if ($quote->isRefused() || $quote->amount === null) {
            return $this->refusedRow($row, (string) $quote->refusal);
        }

        if ($method->requires_reference && blank($row->reference)) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_REFERENCE_REQUIRED);
        }

        return [
            'key' => $row->key,
            'type' => $row->type->value,
            'folio_id' => $folio->id,
            'net_effect' => (string) $quote->amount->negated()->getAmount(),
            'taxes' => $quote->tax !== null ? array_map(static fn ($c): array => ['name' => $c->name, 'amount' => (string) $c->amount->getAmount()], $quote->tax->taxes) : [],
            'refusal' => null,
        ];
    }

    /**
     * @return array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}
     */
    private function refundRow(Property $property, Folio $folio, ManualRowData $row, string $currency): array
    {
        if (preg_match('/\A\d{1,10}(\.\d{1,2})?\z/', $row->amount) !== 1 || ! BigDecimal::of($row->amount)->isPositive()) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $payment = Payment::query()
            ->where('property_id', $property->id)
            ->where('folio_id', $folio->id)
            ->whereNull('refund_of_id')
            ->where('status', PaymentStatus::Completed->value)
            ->with('paymentMethod')
            ->find($row->paymentId);

        if ($payment === null) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_NOT_REFUNDABLE);
        }

        if ($payment->paymentMethod->type === PaymentMethodType::Online) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_ONLINE_REFUND_ONLY);
        }

        $refunded = Money::of((string) ($payment->refunds()->sum('amount') ?: '0'), $currency);
        $pending = Money::of((string) $this->onlineRefundLedger->pendingOnPayment($payment)->toScale(2), $currency);
        $left = Money::of((string) $payment->amount, $currency)->minus($refunded)->minus($pending);
        $wanted = Money::of($row->amount, $currency);

        if ($wanted->isGreaterThan($left)) {
            return $this->refusedRow($row, PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT);
        }

        return [
            'key' => $row->key,
            'type' => $row->type->value,
            'folio_id' => $folio->id,
            'net_effect' => (string) $wanted->getAmount(),
            'taxes' => [],
            'refusal' => null,
        ];
    }

    /**
     * @return array{key: string, type: string, folio_id: int, net_effect: string, taxes: list<array{name: string, amount: string}>, refusal: string|null}
     */
    private function refusedRow(ManualRowData $row, string $refusal): array
    {
        return ['key' => $row->key, 'type' => $row->type->value, 'folio_id' => $row->folioId, 'net_effect' => '0.00', 'taxes' => [], 'refusal' => $refusal];
    }
}
