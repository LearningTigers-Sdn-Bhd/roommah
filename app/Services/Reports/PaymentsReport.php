<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ArrayReportRow;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Payments\PaymentStatus;
use App\Enums\Reports\ColumnAlign;
use App\Enums\Reports\PageOrientation;
use App\Enums\Reports\ReportCategory;
use App\Enums\Reports\ReportKey;
use App\Models\Payments\Payment;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payments and refunds in the range: the folio payments by the posting date of their ledger line, with the receipt, the
 * method, the staff member and the amount. A refund is a negative amount. Every row shows, but only Completed payments
 * count in the total. Payments of the Old system method are left out, as in estatell.
 */
final class PaymentsReport extends StreamingReport
{
    public function key(): ReportKey
    {
        return ReportKey::Payments;
    }

    public function label(): string
    {
        return __('Payments');
    }

    public function category(): ReportCategory
    {
        return ReportCategory::Finance;
    }

    public function defaultOrientation(): PageOrientation
    {
        return PageOrientation::Landscape;
    }

    public function maxRangeDays(): int
    {
        return 366;
    }

    public function defaultSort(): string
    {
        return 'date';
    }

    /**
     * @return list<ReportColumn>
     */
    public function columns(Property $property): array
    {
        return [
            new ReportColumn('date', __('Posted on'), ColumnAlign::Left),
            new ReportColumn('received_on', __('Received on'), ColumnAlign::Left),
            new ReportColumn('receipt', __('Receipt no.'), ColumnAlign::Left),
            new ReportColumn('guest', __('Guest or company'), ColumnAlign::Left),
            new ReportColumn('folio', __('Folio no.'), ColumnAlign::Left),
            new ReportColumn('method', __('Method'), ColumnAlign::Left),
            new ReportColumn('reference', __('Reference'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('notes', __('Notes'), ColumnAlign::Left, defaultVisible: false),
            new ReportColumn('status', __('Status'), ColumnAlign::Left),
            new ReportColumn('staff', __('Staff'), ColumnAlign::Left),
            new ReportColumn('amount', __('Amount'), ColumnAlign::Right, money: true),
        ];
    }

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return iterable<ReportRow>
     */
    public function streamRows(Property $property, ReportFilters $filters, ?array $rowKeys = null): iterable
    {
        return $this->query($property, $filters)
            ->when($rowKeys !== null, static fn (Builder $query) => $query->whereIn('payments.id', array_map(
                static fn (int|string $key): string => str_starts_with((string) $key, 'p:') ? substr((string) $key, 2) : (string) $key,
                $rowKeys,
            )))
            ->orderBy('folio_lines.posting_date')
            ->orderBy('payments.id')
            ->lazy(250)
            ->map(static function (Payment $payment): ArrayReportRow {
                $amount = (string) BigDecimal::of($payment->amount)
                    ->multipliedBy($payment->refund_of_id === null ? 1 : -1)
                    ->toScale(2);
                $folio = $payment->folio;
                $guest = $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? $folio->reservation->booker->full_name;
                $receipt = (string) ($payment->receipt_number ?? '');

                return new ArrayReportRow('p:'.$payment->id, [
                    'date' => CarbonImmutable::parse((string) $payment->getAttribute('business_date'))->format('j M Y'),
                    'received_on' => $payment->received_on->format('j M Y'),
                    'receipt' => $receipt,
                    'guest' => (string) $guest,
                    'folio' => $folio->number,
                    'method' => $payment->paymentMethod->name,
                    'reference' => (string) ($payment->reference ?? ''),
                    'notes' => (string) ($payment->notes ?? ''),
                    'status' => $payment->status->label(),
                    'staff' => (string) ($payment->receiver->name ?? ''),
                    'amount' => Money::display($amount),
                ], [
                    'date' => (string) $payment->getAttribute('business_date'),
                    'received_on' => $payment->received_on->toDateString(),
                    'receipt' => $receipt,
                    'guest' => (string) $guest,
                    'folio' => $folio->number,
                    'method' => $payment->paymentMethod->name,
                    'reference' => (string) ($payment->reference ?? ''),
                    'notes' => (string) ($payment->notes ?? ''),
                    'status' => $payment->status->label(),
                    'staff' => (string) ($payment->receiver->name ?? ''),
                    'amount' => $amount,
                ]);
            });
    }

    /**
     * The Completed amount only: Pending, Failed and Voided rows add nothing. A refund is already negative.
     *
     * @param  iterable<ReportRow>  $rows
     */
    public function totals(iterable $rows): ReportTotals
    {
        $amount = BigDecimal::zero();

        foreach ($rows as $row) {
            if ($row->values()['status'] === PaymentStatus::Completed->label()) {
                $amount = $amount->plus((string) $row->values()['amount']);
            }
        }

        return new ReportTotals([
            'date' => null,
            'received_on' => null,
            'receipt' => null,
            'guest' => null,
            'folio' => null,
            'method' => null,
            'reference' => null,
            'notes' => null,
            'status' => null,
            'staff' => null,
            'amount' => Money::format($amount),
        ]);
    }

    /**
     * @return Builder<Payment>
     */
    private function query(Property $property, ReportFilters $filters): Builder
    {
        return Payment::query()
            ->join('folio_lines', 'folio_lines.id', '=', 'payments.folio_line_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'payments.payment_method_id')
            ->where('payment_methods.type', '!=', PaymentMethodType::OldSystem->value)
            ->where('payments.property_id', $property->id)
            ->whereBetween('folio_lines.posting_date', [$filters->from, $filters->to])
            ->select('payments.*', 'folio_lines.posting_date as business_date')
            ->with(['folio.reservation.booker', 'folio.payerGuest', 'folio.payerCompany', 'paymentMethod', 'receiver']);
    }
}
