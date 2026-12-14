<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Data\CityLedger\StatementData;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Services\CityLedger\ArInvoiceBalance;
use App\Services\CityLedger\ArPaymentBalance;
use App\Services\CityLedger\StatementBuilder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The company portal's read-only statements: the statement, its live invoices, its non-void payments and the
 * slips it sent. Every query is scoped by the link's company and property.
 */
final class PortalStatements
{
    public function __construct(
        private StatementBuilder $statements,
        private ArInvoiceBalance $invoiceBalance,
        private ArPaymentBalance $paymentBalance,
    ) {}

    public function statement(Company $company, CarbonImmutable $from, CarbonImmutable $to): StatementData
    {
        return $this->statements->build($company, $from, $to);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function invoices(Company $company): array
    {
        return array_values(ArInvoice::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->where('status', '<>', 'void')
            ->orderByDesc('issued_on')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn (ArInvoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'type' => $invoice->type->value,
                'type_label' => $invoice->type->label(),
                'issued_on' => $invoice->issued_on->toDateString(),
                'due_on' => $invoice->due_on?->toDateString(),
                'amount' => (string) $invoice->amount,
                'status' => $invoice->status->value,
                'status_label' => $invoice->status->label(),
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payments(Company $company): array
    {
        return array_values(ArPayment::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->whereNull('voided_at')
            ->with('paymentMethod:id,name')
            ->orderByDesc('received_on')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn (ArPayment $payment): array => [
                'id' => $payment->id,
                'receipt_number' => $payment->receipt_number,
                'received_on' => $payment->received_on->toDateString(),
                'method' => (string) $payment->paymentMethod?->name,
                'amount' => (string) $payment->amount,
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function proofs(Company $company): array
    {
        return array_values($company->paymentProofs()
            ->with('invoice:id,number')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(static fn ($proof): array => [
                'id' => $proof->id,
                'amount' => (string) $proof->amount,
                'reference' => $proof->reference,
                'status' => $proof->status->value,
                'status_label' => $proof->status->label(),
                'sent_on' => $proof->created_at?->toDateString(),
                'invoice_number' => $proof->invoice?->number,
                'reject_reason' => $proof->reject_reason,
            ])
            ->all());
    }

    /**
     * Open balance (open invoices less credit), overdue and credit, as at the statement's end date.
     *
     * @return array{balance: string, overdue: string, credit: string, open_count: int}
     */
    public function summary(Company $company, CarbonImmutable $asAt): array
    {
        $open = ArInvoice::query()
            ->where('property_id', $company->property_id)
            ->where('company_id', $company->id)
            ->where('status', ArInvoiceStatus::Open->value)
            ->get();

        $balance = BigDecimal::zero();
        $overdue = BigDecimal::zero();

        $balances = $this->invoiceBalance->forInvoices($open);

        foreach ($open as $invoice) {
            $owed = BigDecimal::of($balances[$invoice->id]);
            $balance = $balance->plus($owed);

            if ($invoice->due_on !== null && $invoice->due_on->lt($asAt)) {
                $overdue = $overdue->plus($owed);
            }
        }

        $credit = BigDecimal::zero();

        $paymentIds = array_values(ArPayment::query()->where('property_id', $company->property_id)->where('company_id', $company->id)->pluck('id')->map(intval(...))->all());

        foreach ($this->paymentBalance->unallocatedFor($paymentIds) as $unallocated) {
            $credit = $credit->plus($unallocated);
        }

        $credit = BigDecimal::max($credit, BigDecimal::zero());

        return [
            'balance' => (string) BigDecimal::max($balance->minus($credit), BigDecimal::zero())->toScale(2),
            'overdue' => (string) $overdue->toScale(2),
            'credit' => (string) $credit->toScale(2),
            'open_count' => $open->count(),
        ];
    }
}
