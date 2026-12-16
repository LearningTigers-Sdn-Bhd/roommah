<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Payments\PaymentStatus;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;
use App\Models\Reservations\ReservationUnit;
use App\Services\Folio\FolioBalance;
use App\Services\Reservations\LineSourceUnits;

final class GuestStayBill
{
    public function __construct(private FolioBalance $balance, private LineSourceUnits $sources) {}

    public function folio(ReservationUnit $stay): ?Folio
    {
        return Folio::query()->where('property_id', $stay->property_id)->where('reservation_unit_id', $stay->id)
            ->where('reservation_id', $stay->reservation_id)->where('type', FolioType::Unit)
            ->where('status', '<>', FolioStatus::Voided)->whereNull('payer_company_id')->first();
    }

    /** @return array{number: string, amount: string, currency: string, receivedOn: string}|null */
    public function receipt(ReservationUnit $stay, int $id): ?array
    {
        $folio = $this->folio($stay);
        if ($folio === null) {
            return null;
        }

        $payment = Payment::query()->where('property_id', $stay->property_id)->where('folio_id', $folio->id)
            ->whereNull('refund_of_id')->where('status', PaymentStatus::Completed)->find($id);
        if ($payment === null || $payment->receipt_number === null) {
            return null;
        }

        return ['number' => $payment->receipt_number, 'amount' => $payment->amount,
            'currency' => $stay->property->settings->currency, 'receivedOn' => $payment->received_on->toDateString()];
    }

    /** @return array<string, mixed> */
    public function for(ReservationUnit $stay): array
    {
        $folio = $this->folio($stay);
        $currency = $stay->property->settings->currency;
        if ($folio === null) {
            return ['currency' => $currency, 'balance' => null, 'lines' => [], 'assistanceRequired' => true];
        }
        $lines = FolioLine::query()->where('property_id', $stay->property_id)->where('folio_id', $folio->id)->orderBy('id')->get();
        if (array_any($this->sources->for($lines), static fn (int $owner): bool => $owner !== $stay->id)) {
            return ['currency' => $currency, 'balance' => null, 'lines' => [], 'assistanceRequired' => true];
        }

        return ['currency' => $currency, 'balance' => $this->balance->forFolio($folio), 'assistanceRequired' => false,
            'receipts' => Payment::query()->where('property_id', $stay->property_id)->where('folio_id', $folio->id)
                ->whereNull('refund_of_id')->where('status', PaymentStatus::Completed)->whereNotNull('receipt_number')
                ->orderByDesc('id')->get(['id', 'receipt_number'])->map(static fn (Payment $payment): array => [
                    'id' => $payment->id, 'number' => $payment->receipt_number,
                ])->all(),
            'lines' => $lines->map(static fn (FolioLine $line): array => [
                'date' => $line->service_date->toDateString(), 'amount' => $line->amount, 'kind' => $line->kind->value,
            ])->all()];
    }
}
