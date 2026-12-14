<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\StatementData;
use App\Data\CityLedger\StatementLineData;
use App\Models\Companies\Company;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class StatementBuilder
{
    public function __construct(private AgingReport $agingReport) {}

    public function build(Company $company, CarbonImmutable $from, CarbonImmutable $to): StatementData
    {
        $entries = DB::query()->fromSub($this->entries($company), 'entries');
        $opening = (string) BigDecimal::of((string) (clone $entries)
            ->where('posted_on', '<', $from->toDateString())->sum('amount'))->toScale(2);
        $rows = $entries->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])
            ->orderBy('posted_on')->orderBy('priority')->orderBy('number')->get();

        $balance = $opening;
        $lines = [];
        foreach ($rows as $row) {
            $balance = (string) BigDecimal::of($balance)->plus($row->amount)->toScale(2);
            $lines[] = new StatementLineData(
                date: $row->posted_on,
                kind: $row->kind,
                label: match ($row->kind) {
                    'invoice' => __('Invoice'),
                    'credit_note' => __('Credit note'),
                    'payment' => __('Payment'),
                    'reversal' => __('Reversal'),
                    default => throw new \LogicException('Unknown statement entry type.'),
                },
                number: $row->number,
                description: trim((string) $row->description),
                amount: (string) $row->amount,
                balance: $balance,
            );
        }

        return new StatementData(
            companyId: $company->id,
            companyName: $company->name,
            from: $from->toDateString(),
            to: $to->toDateString(),
            openingBalance: $opening,
            lines: $lines,
            closingBalance: $balance,
            aging: $this->agingReport->forCompany($company, $to),
        );
    }

    // A void is a new entry on the correction date. Allocations never change the account total.
    private function entries(Company $company): Builder
    {
        $documents = DB::table('ar_invoice_records')
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id);
        $payments = DB::table('ar_payment_records as p')
            ->join('payment_methods as m', 'm.id', '=', 'p.payment_method_id')
            ->where('p.property_id', $company->property_id)
            ->where('p.company_id', $company->id);

        return (clone $documents)
            ->selectRaw("issued_on AS posted_on, type AS kind, number, reason AS description, amount,
                CASE WHEN type = 'invoice' THEN 0 ELSE 1 END AS priority")
            ->unionAll((clone $payments)->selectRaw("p.posted_on, 'payment', p.receipt_number,
                concat_ws(' ', m.name, p.reference), -p.amount, 2"))
            ->unionAll($documents->whereNotNull('voided_on')
                ->selectRaw("voided_on, 'reversal', number, reason, -amount, 3"))
            ->unionAll($payments->whereNotNull('p.voided_on')
                ->selectRaw("p.voided_on, 'reversal', p.receipt_number, p.reference, p.amount, 3"));
    }
}
