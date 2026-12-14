<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\Companies\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Requests\CityLedger\StatementRangeRequest;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Portal\PortalStatements;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The portal's statement, invoices, payments and slips, all read-only and scoped to the linked company.
 */
final class PortalStatementController extends Controller
{
    public function show(
        StatementRangeRequest $request,
        Property $property,
        PortalStatements $statements,
        PropertyBusinessDate $businessDate,
    ): Response {
        $company = $this->company();
        $business = $businessDate->date($property);

        return Inertia::render('portal/statements', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'statement' => $statements->statement($company, $request->fromDate($business), $request->toDate($business)),
            'summary' => $statements->summary($company, $request->toDate($business)),
            'invoices' => $statements->invoices($company),
            'payments' => $statements->payments($company),
            'proofs' => $statements->proofs($company),
            'canSendProof' => $company->status !== CompanyStatus::Suspended,
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    private function company(): Company
    {
        $link = EnsurePortalAccess::link(request());

        if (! $link instanceof CompanyUser) {
            abort(404);
        }

        return $link->company;
    }
}
