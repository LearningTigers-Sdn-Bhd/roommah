<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Data\CityLedger\ArInvoiceRowData;
use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Property\Property;
use App\Support\SearchPattern;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The city ledger document list: every invoice and credit note of the property, newest first, with filters.
 * Balance and overdue are calculated from the source rows, never stored.
 */
final class ArInvoiceDirectory
{
    public function __construct(private ArInvoiceBalance $invoiceBalance) {}

    /**
     * @return list<ArInvoiceRowData>
     */
    public function forProperty(Property $property, string $search, string $type, string $status, CarbonImmutable $businessDate): array
    {
        $pattern = SearchPattern::contains(mb_strtolower($search));

        $invoices = ArInvoice::query()
            ->with('company:id,name')
            ->where('property_id', $property->id)
            ->when($type !== '', static fn ($query) => $query->where('type', $type))
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when(trim($search) !== '', static fn ($query) => $query->where(static fn ($inner) => $inner
                ->whereRaw('lower(number) like ?', [$pattern])
                ->orWhereHas('company', static fn ($company) => $company->whereRaw('lower(name) like ?', [$pattern]))))
            ->orderByDesc('issued_on')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $balances = $this->invoiceBalance->forInvoices($invoices);

        return array_values($invoices->map(static function (ArInvoice $invoice) use ($businessDate, $balances): ArInvoiceRowData {
            $isCreditNote = $invoice->type === ArInvoiceType::CreditNote;
            $balance = $isCreditNote || $invoice->status === ArInvoiceStatus::Void
                ? null
                : $balances[$invoice->id];
            $overdue = ! $isCreditNote
                && $invoice->status === ArInvoiceStatus::Open
                && $invoice->due_on !== null
                && $invoice->due_on->lt($businessDate)
                && BigDecimal::of((string) $balance)->isPositive();

            return new ArInvoiceRowData(
                id: $invoice->id,
                number: $invoice->number,
                type: $invoice->type->value,
                typeLabel: $invoice->type->label(),
                companyId: $invoice->company_id,
                companyName: (string) $invoice->company?->name,
                issuedOn: $invoice->issued_on->toDateString(),
                dueOn: $invoice->due_on?->toDateString(),
                amount: (string) $invoice->amount,
                balance: $balance,
                status: $invoice->status->value,
                statusLabel: $invoice->status->label(),
                overdue: $overdue,
            );
        })->all());
    }
}
