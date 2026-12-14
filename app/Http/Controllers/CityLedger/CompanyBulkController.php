<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\Companies\BulkCreateCompanies;
use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\BulkCompanyRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bulk add companies: typed rows or a file the frontend has read, saved all or nothing.
 */
final class CompanyBulkController extends Controller
{
    public function create(Property $property): Response
    {
        return Inertia::render('city-ledger/companies/bulk', [
            'types' => CompanyType::options(),
            'markets' => CompanyMarket::options(),
        ]);
    }

    public function store(BulkCompanyRequest $request, Property $property, BulkCreateCompanies $bulkCreateCompanies): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $created = $bulkCreateCompanies($actor, $property, $request->rows());

        Toast::success(__(':count companies added.', ['count' => $created->count()]));

        return to_route('finance.city-ledger.companies.index', ['property' => $property->code]);
    }
}
