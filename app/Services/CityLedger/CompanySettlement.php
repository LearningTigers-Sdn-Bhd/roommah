<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\Companies\Company;
use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\CityLedgerSettlement;
use App\Services\Folio\FolioBalance;
use Brick\Math\BigDecimal;

/**
 * The real settlement answer for the folio header and group check-out: a company-paid Open folio with a balance
 * and direct billing on may settle. Over the limit only warns, because settling adds no debt.
 */
final class CompanySettlement implements CityLedgerSettlement
{
    public function __construct(
        private FolioBalance $folioBalance,
        private CreditExposure $creditExposure,
    ) {}

    public function canSettle(Folio $folio): bool
    {
        if ($folio->status !== FolioStatus::Open || $folio->payer_company_id === null) {
            return false;
        }

        $company = $this->companyOf($folio);

        if (! $company instanceof Company || $company->status !== CompanyStatus::Active || ! $company->direct_bill_enabled) {
            return false;
        }

        return BigDecimal::of($this->folioBalance->forFolio($folio))->isPositive();
    }

    public function invoiceId(Folio $folio): ?int
    {
        return ArInvoice::query()->where('property_id', $folio->property_id)->where('folio_id', $folio->id)
            ->invoices()->notVoid()->value('id');
    }

    public function creditWarning(Folio $folio): ?string
    {
        $company = $this->companyOf($folio);

        if (! $company instanceof Company) {
            return null;
        }

        $figures = $this->creditExposure->forCompany($company);

        if ($figures['limit'] === null) {
            return null;
        }

        $over = BigDecimal::of($figures['exposure'])->minus($figures['limit']);

        return $over->isPositive()
            ? (string) __(':company is over its credit limit by :amount. The invoice is still issued.', [
                'company' => $company->name,
                'amount' => (string) $over->toScale(2),
            ])
            : null;
    }

    private function companyOf(Folio $folio): ?Company
    {
        return $folio->payer_company_id === null
            ? null
            : Company::query()->where('property_id', $folio->property_id)->find($folio->payer_company_id);
    }
}
