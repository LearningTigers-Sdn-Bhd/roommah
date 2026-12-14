<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\StatementRangeRequest;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\CityLedger\StatementBuilder;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company's statement of account for a date range, defaulting to the month of the business date.
 */
final class CompanyStatementController extends Controller
{
    public function show(
        StatementRangeRequest $request,
        Property $property,
        Company $company,
        StatementBuilder $statementBuilder,
        PropertyBusinessDate $businessDate,
    ): Response {
        $today = $businessDate->date($property);

        return Inertia::render('city-ledger/companies/statement', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'statement' => $statementBuilder->build($company, $request->fromDate($today), $request->toDate($today)),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }
}
