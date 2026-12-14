<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\Folio\FolioStatus;
use App\Models\CityLedger\ArInvoice;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a company owes or may owe: its open city ledger balance plus the balances of its Open company-paid
 * folios, whatever the status of their reservation. A total below 0 counts as 0. Limits are compared against
 * this figure only, so moving a folio balance into an invoice adds no exposure. Reads only.
 */
final class CreditExposure
{
    /**
     * @return array{openAr: string, openFolios: string, exposure: string, limit: string|null, headroom: string|null}
     */
    public function forCompany(Company $company): array
    {
        return $this->forCompanies(collect([$company]))[$company->id];
    }

    /**
     * @param  Collection<int, Company>  $companies
     * @return array<int, array{openAr: string, openFolios: string, exposure: string, limit: string|null, headroom: string|null}>
     */
    public function forCompanies(Collection $companies): array
    {
        $ids = array_values(array_map(intval(...), $companies->pluck('id')->all()));
        $openAr = $this->openAr($ids, (int) $companies->first()?->property_id);
        $openFolios = $this->openFolios($ids, (int) ($companies->first()?->property_id));
        $figures = [];

        foreach ($companies as $company) {
            $exposure = BigDecimal::of($openAr[$company->id])->plus($openFolios[$company->id]);
            $limit = $company->credit_limit === null ? null : (string) $company->credit_limit;

            $figures[$company->id] = [
                'openAr' => $openAr[$company->id],
                'openFolios' => $openFolios[$company->id],
                'exposure' => (string) $exposure->toScale(2),
                'limit' => $limit,
                'headroom' => $limit === null ? null : (string) BigDecimal::of($limit)->minus($exposure)->toScale(2),
            ];
        }

        return $figures;
    }

    /**
     * @param  array{exposure: string, limit: string|null}  $figures
     */
    public function isOverLimit(array $figures): bool
    {
        return $figures['limit'] !== null && BigDecimal::of($figures['exposure'])->isGreaterThan($figures['limit']);
    }

    /**
     * Invoices plus non-void credit notes minus non-void payments, never below 0. Allocations cancel out.
     *
     * @param  list<int>  $companyIds
     * @return array<int, string>
     */
    private function openAr(array $companyIds, int $propertyId): array
    {
        if ($companyIds === []) {
            return [];
        }

        $documents = ArInvoice::query()
            ->where('property_id', $propertyId)
            ->whereIn('company_id', $companyIds)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->groupBy('company_id')
            ->selectRaw('company_id, SUM(amount)::numeric(14, 2) AS total')
            ->pluck('total', 'company_id');

        $payments = ArPayment::query()
            ->where('property_id', $propertyId)
            ->whereIn('company_id', $companyIds)
            ->whereNull('voided_at')
            ->groupBy('company_id')
            ->selectRaw('company_id, SUM(amount)::numeric(14, 2) AS total')
            ->pluck('total', 'company_id');

        $balances = [];

        foreach ($companyIds as $id) {
            $balance = BigDecimal::of((string) ($documents[$id] ?? '0'))->minus((string) ($payments[$id] ?? '0'));
            $balances[$id] = $balance->isPositive() ? (string) $balance->toScale(2) : '0.00';
        }

        return $balances;
    }

    /**
     * The balances above 0 of the companies' Open company-paid folios. A settled folio is Closed, so it moves
     * into open AR and never counts twice.
     *
     * @param  list<int>  $companyIds
     * @return array<int, string>
     */
    public function openFolios(array $companyIds, int $propertyId): array
    {
        $totals = array_fill_keys($companyIds, '0.00');

        if ($companyIds === []) {
            return $totals;
        }

        $rows = DB::table('folio_lines')
            ->join('folios', 'folios.id', '=', 'folio_lines.folio_id')
            ->where('folios.property_id', $propertyId)
            ->whereIn('folios.payer_company_id', $companyIds)
            ->where('folios.status', FolioStatus::Open->value)
            ->groupBy('folio_lines.folio_id', 'folios.payer_company_id')
            ->selectRaw('folios.payer_company_id AS company_id, SUM(folio_lines.amount)::numeric(14, 2) AS balance')
            ->get();

        foreach ($rows as $row) {
            if (BigDecimal::of((string) $row->balance)->isPositive()) {
                $id = (int) $row->company_id;
                $totals[$id] = (string) BigDecimal::of($totals[$id])->plus((string) $row->balance)->toScale(2);
            }
        }

        return $totals;
    }
}
