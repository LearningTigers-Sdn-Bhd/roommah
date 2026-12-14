<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\AgingReportData;
use App\Data\CityLedger\AgingRowData;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What companies owe by days past due as at a date, with unapplied credit as a negative column. Only outstanding
 * invoices with a balance above 0 count, each by its own balance. A company with nothing owed and no credit is
 * left out. The total reconciles to city ledger AR. Reads only, in a constant number of queries.
 */
final class AgingReport
{
    /**
     * @var list<string>
     */
    private const array BUCKETS = ['current', 'days1to30', 'days31to60', 'days61to90', 'over90'];

    public function __construct(private ArInvoiceBalance $invoiceBalance) {}

    public function build(Property $property, CarbonImmutable $asAt): AgingReportData
    {
        $rows = $this->rows($property, $asAt, null);
        $sums = array_fill_keys([...self::BUCKETS, 'credit', 'total'], BigDecimal::zero());

        foreach ($rows as $row) {
            foreach ([
                'current' => $row->current,
                'days1to30' => $row->days1to30,
                'days31to60' => $row->days31to60,
                'days61to90' => $row->days61to90,
                'over90' => $row->over90,
                'credit' => $row->credit,
                'total' => $row->total,
            ] as $key => $figure) {
                $sums[$key] = $sums[$key]->plus($figure);
            }
        }

        $totals = array_map(static fn (BigDecimal $sum): string => (string) $sum->toScale(2), $sums);

        return new AgingReportData(
            asAt: $asAt->toDateString(),
            rows: $rows,
            totals: new AgingRowData(null, __('Total'), ...array_values($totals)),
        );
    }

    /**
     * One company's row as at a date, with zeros when it owes nothing.
     */
    public function forCompany(Company $company, CarbonImmutable $asAt): AgingRowData
    {
        return $this->rows($company->property, $asAt, $company)[0]
            ?? new AgingRowData($company->id, $company->name, '0.00', '0.00', '0.00', '0.00', '0.00', '0.00', '0.00');
    }

    /**
     * @return list<AgingRowData>
     */
    private function rows(Property $property, CarbonImmutable $asAt, ?Company $company): array
    {
        $buckets = [];

        $invoices = $this->openInvoices($property, $asAt, $company);
        foreach ($invoices as $invoice) {
            $balance = (string) $invoice->getAttribute('outstanding');
            $due = $invoice->due_on;
            $daysPastDue = $due === null ? 0 : (int) $due->startOfDay()->diffInDays($asAt->startOfDay(), false);
            $bucket = $this->bucket($daysPastDue);
            $buckets[$invoice->company_id][$bucket] = (string) BigDecimal::of($buckets[$invoice->company_id][$bucket] ?? '0.00')->plus($balance)->toScale(2);
        }

        $credits = $this->credits($property, $asAt, $company);
        $companyIds = array_values(array_unique([...array_keys($buckets), ...array_keys($credits)]));
        $names = Company::query()->where('property_id', $property->id)->whereIn('id', $companyIds)->pluck('name', 'id');

        $rows = array_map(function (int $id) use ($buckets, $credits, $names): AgingRowData {
            $owed = $buckets[$id] ?? [];
            $credit = BigDecimal::of($credits[$id] ?? '0.00')->negated();
            $total = array_reduce(
                self::BUCKETS,
                static fn (BigDecimal $sum, string $key): BigDecimal => $sum->plus($owed[$key] ?? '0.00'),
                $credit,
            );

            return new AgingRowData(
                $id,
                (string) $names->get($id, ''),
                $owed['current'] ?? '0.00',
                $owed['days1to30'] ?? '0.00',
                $owed['days31to60'] ?? '0.00',
                $owed['days61to90'] ?? '0.00',
                $owed['over90'] ?? '0.00',
                (string) $credit->toScale(2),
                (string) $total->toScale(2),
            );
        }, $companyIds);

        usort($rows, static fn (AgingRowData $a, AgingRowData $b): int => strcasecmp($a->companyName, $b->companyName));

        return $rows;
    }

    /** @return Collection<int, ArInvoice> */
    public function openInvoices(Property $property, CarbonImmutable $asAt, ?Company $company): Collection
    {
        $date = $asAt->toDateString();

        return ArInvoice::query()
            ->from('ar_invoice_records as ar_invoices')
            ->where('ar_invoices.property_id', $property->id)
            ->where('ar_invoices.type', ArInvoiceType::Invoice->value)
            ->where('ar_invoices.issued_on', '<=', $date)
            ->whereRaw('(ar_invoices.voided_on IS NULL OR ar_invoices.voided_on > ?)', [$date])
            ->when($company instanceof Company, static fn ($query) => $query->where('ar_invoices.company_id', $company->id))
            ->addSelect('ar_invoices.*')
            ->selectSub(
                ArInvoice::query()
                    ->from('ar_invoice_records as credits')
                    ->selectRaw('COALESCE(SUM(credits.amount), 0)')
                    ->whereColumn('credits.credit_for_invoice_id', 'ar_invoices.id')
                    ->where('credits.issued_on', '<=', $date)
                    ->whereRaw('(credits.voided_on IS NULL OR credits.voided_on > ?)', [$date]),
                'credited',
            )
            ->selectSub(
                ArAllocation::query()->from('ar_allocation_records as ar_allocations')
                    ->selectRaw('COALESCE(SUM(ar_allocations.amount), 0)')
                    ->whereColumn('ar_allocations.ar_invoice_id', 'ar_invoices.id')
                    ->where('ar_allocations.posted_on', '<=', $date)
                    ->whereRaw('(ar_allocations.reversed_on IS NULL OR ar_allocations.reversed_on > ?)', [$date]),
                'allocated',
            )
            ->get()->filter(function (ArInvoice $invoice): bool {
                $balance = $this->invoiceBalance->fromFigures(
                    (string) $invoice->amount,
                    (string) $invoice->getAttribute('credited'),
                    (string) $invoice->getAttribute('allocated'),
                );
                $invoice->setAttribute('outstanding', $balance);

                return BigDecimal::of($balance)->isPositive();
            });
    }

    private function bucket(int $daysPastDue): string
    {
        return match (true) {
            $daysPastDue <= 0 => 'current',
            $daysPastDue <= 30 => 'days1to30',
            $daysPastDue <= 60 => 'days31to60',
            $daysPastDue <= 90 => 'days61to90',
            default => 'over90',
        };
    }

    /**
     * @return array<int, string>
     */
    public function credits(Property $property, CarbonImmutable $asAt, ?Company $company): array
    {
        $date = $asAt->toDateString();
        $payments = ArPayment::query()->from('ar_payment_records as ar_payments')
            ->where('ar_payments.property_id', $property->id)
            ->where('ar_payments.posted_on', '<=', $date)
            ->whereRaw('(ar_payments.voided_on IS NULL OR ar_payments.voided_on > ?)', [$date])
            ->when($company instanceof Company, static fn ($query) => $query->where('ar_payments.company_id', $company->id))
            ->groupBy('ar_payments.company_id')
            ->selectRaw('ar_payments.company_id, SUM(ar_payments.amount) AS total')
            ->pluck('total', 'company_id');

        $allocated = ArAllocation::query()
            ->from('ar_allocation_records as ar_allocations')
            ->join('ar_payment_records as ar_payments', 'ar_payments.id', '=', 'ar_allocations.ar_payment_id')
            ->where('ar_payments.property_id', $property->id)
            ->where('ar_payments.posted_on', '<=', $date)
            ->whereRaw('(ar_payments.voided_on IS NULL OR ar_payments.voided_on > ?)', [$date])
            ->where('ar_allocations.posted_on', '<=', $date)
            ->whereRaw('(ar_allocations.reversed_on IS NULL OR ar_allocations.reversed_on > ?)', [$date])
            ->when($company instanceof Company, static fn ($query) => $query->where('ar_payments.company_id', $company->id))
            ->groupBy('ar_payments.company_id')
            ->selectRaw('ar_payments.company_id, SUM(ar_allocations.amount) AS total')
            ->pluck('total', 'company_id');

        $credits = [];

        foreach ($payments as $companyId => $total) {
            $left = BigDecimal::of((string) $total)->minus((string) ($allocated[$companyId] ?? '0'));

            if ($left->isPositive()) {
                $credits[(int) $companyId] = (string) $left->toScale(2);
            }
        }

        return $credits;
    }
}
