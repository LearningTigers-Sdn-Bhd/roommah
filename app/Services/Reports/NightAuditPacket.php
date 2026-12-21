<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\BusinessDates\BusinessDateStatus;
use App\Enums\NightAudit\AuditStatus;
use App\Enums\Payments\PaymentStatus;
use App\Models\NightAudit\NightAudit;
use App\Models\Property\Property;
use App\Services\Meals\MealCounts;
use App\Services\NightAudit\AuditExceptionAdvice;
use App\Support\SafePdfFactory;
use Barryvdh\DomPDF\PDF;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The PDF of one completed audit: statistics, revenue, payments, meals, exceptions and steps. Reads only. */
final class NightAuditPacket
{
    public function __construct(private SafePdfFactory $pdf, private MealCounts $meals, private AuditExceptionAdvice $advice) {}

    /** The completed audit of a closed business date, or a 404. */
    public function audit(Property $property, string $date): NightAudit
    {
        return NightAudit::query()->where('property_id', $property->id)->where('status', AuditStatus::Completed->value)
            ->whereHas('businessDate', static fn ($dates) => $dates->where('property_id', $property->id)->where('date', $date)->where('status', BusinessDateStatus::Closed->value))
            ->with(['businessDate', 'runBy', 'steps', 'exceptions' => static fn ($rows) => $rows->orderBy('id'), 'exceptions.unit.reservation'])
            ->firstOrFail();
    }

    public function make(Property $property, NightAudit $audit): PDF
    {
        $day = $audit->businessDate->date->toDateString();
        $payments = $this->payments($property->id, $day);
        $revenue = DB::table('daily_revenue as r')->join('transaction_codes as c', 'c.id', '=', 'r.transaction_code_id')
            ->where('r.property_id', $property->id)->where('c.property_id', $property->id)->where('r.business_date', $day)
            ->orderBy('c.code')->get(['c.code', 'c.name', 'r.amount', 'r.line_count']);

        return $this->pdf->fromView('pdf.night-audit-packet', [
            'propertyName' => $property->name,
            'currency' => $property->loadMissing('settings')->settings?->currency,
            'audit' => $audit,
            'date' => CarbonImmutable::parse($day),
            'completedAt' => $audit->completed_at?->setTimezone($property->settings->time_zone ?? config('app.timezone'))->format('j M Y H:i'),
            'stats' => DB::table('daily_statistics')->where('property_id', $property->id)->where('business_date', $day)->first(),
            'revenue' => $revenue,
            'revenueTotal' => $this->total($revenue, 'amount'),
            'payments' => $payments,
            'paymentTotal' => $this->total($payments, 'total'),
            'meals' => $this->meals->between($property, CarbonImmutable::parse($day)->addDay(), CarbonImmutable::parse($day)->addDay()),
            'advice' => $this->advice,
        ]);
    }

    /**
     * Folio payments posted on the date, refunds as one negative row. City ledger receipts are listed apart.
     *
     * @return Collection<int, \stdClass>
     */
    private function payments(int $property, string $day): Collection
    {
        $folio = DB::table('payments as p')
            ->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->join('folio_lines as l', 'l.id', '=', 'p.folio_line_id')
            ->where('p.property_id', $property)->where('m.property_id', $property)->where('l.property_id', $property)
            ->where('p.status', PaymentStatus::Completed->value)->where('l.posting_date', $day)
            ->selectRaw('CASE WHEN p.refund_of_id IS NULL THEN m.name END AS method, SUM(p.amount) AS total, COUNT(*) AS entries')
            ->groupByRaw('1')->orderBy('method')->get();

        $ledger = DB::table('ar_payments as p')->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->where('p.property_id', $property)->where('m.property_id', $property)->where('p.received_on', $day)
            // A voided receipt has a reversal row; AR entries are never edited.
            ->whereNotExists(static fn ($query) => $query->from('ar_reversals')->whereColumn('ar_reversals.payment_id', 'p.id'))
            ->selectRaw("m.name || ' (city ledger)' AS method, SUM(p.amount) AS total, COUNT(*) AS entries")
            ->groupBy('m.name')->orderBy('m.name')->get();

        return $folio->concat($ledger);
    }

    /** @param Collection<int, \stdClass> $rows */
    private function total(Collection $rows, string $key): string
    {
        return (string) $rows->reduce(static fn (BigDecimal $sum, object $row): BigDecimal => $sum->plus((string) $row->{$key}), BigDecimal::zero()->toScale(2));
    }
}
