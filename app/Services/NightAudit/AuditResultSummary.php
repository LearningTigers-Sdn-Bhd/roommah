<?php

declare(strict_types=1);

namespace App\Services\NightAudit;

use App\Enums\Payments\PaymentStatus;
use App\Models\NightAudit\NightAudit;
use Illuminate\Support\Facades\DB;

final class AuditResultSummary
{
    public function __construct(private AuditExceptionAdvice $advice) {}

    /**
     * @param  array<string,int>  $exceptions
     * @return list<string>
     */
    public function completed(NightAudit $audit, array $exceptions): array
    {
        $day = $audit->businessDate->date->toDateString();
        $property = $audit->property_id;
        $currency = $audit->property->loadMissing('settings')->settings?->currency;
        $stats = DB::table('daily_statistics')->where('property_id', $property)->where('business_date', $day)->first();
        $lines = [];
        if ($stats !== null) {
            $lines[] = __('Occupancy :occupancy% · ADR :adr · RevPAR :revpar', ['occupancy' => $stats->occupancy, 'adr' => $stats->adr, 'revpar' => $stats->revpar]);
            $lines[] = __('Arrivals :a · Departures :d · No-shows :n · In house :g', ['a' => $stats->arrivals, 'd' => $stats->departures, 'n' => $stats->no_shows, 'g' => $stats->in_house_guests]);
            $lines[] = __('Revenue and payments in :currency', ['currency' => $currency]);
            $codes = DB::table('daily_revenue as r')->join('transaction_codes as c', 'c.id', '=', 'r.transaction_code_id')
                ->where('r.property_id', $property)->where('c.property_id', $property)->where('r.business_date', $day)
                ->orderBy('c.code')->get(['c.code', 'r.amount']);
            foreach ($codes as $code) {
                $lines[] = $code->code.' · '.$code->amount;
            }
            array_push($lines, ...$this->payments($property, $day));
        }
        foreach ($exceptions as $reason => $count) {
            $lines[] = $count.' × '.$this->advice->message($reason);
        }

        return $lines;
    }

    /** @return list<string> */
    private function payments(int $property, string $day): array
    {
        $payments = DB::table('payments as p')
            ->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->join('folio_lines as l', 'l.id', '=', 'p.folio_line_id')
            ->where('p.property_id', $property)->where('m.property_id', $property)->where('l.property_id', $property)
            ->where('p.status', PaymentStatus::Completed->value)->where('l.posting_date', $day)
            ->selectRaw('CASE WHEN p.refund_of_id IS NULL THEN m.name END AS method, SUM(p.amount) AS total, COUNT(*) AS entries')
            ->groupByRaw('1')->orderBy('method')->get();
        $lines = [];
        foreach ($payments as $row) {
            $lines[] = ($row->method ?? __('Refunds')).' ('.$row->entries.') · '.$row->total;
        }

        return $lines;
    }
}
