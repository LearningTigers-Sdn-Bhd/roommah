<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\Companies\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Portal\PortalStatements;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One property's portal dashboard for the linked company.
 */
final class PortalPropertyController extends Controller
{
    public function show(
        Property $property,
        PortalStatements $statements,
        PropertyBusinessDate $businessDate,
    ): Response {
        $link = EnsurePortalAccess::link(request());

        if (! $link instanceof CompanyUser) {
            abort(404);
        }

        $company = $link->company;
        $today = $businessDate->date($property);

        return Inertia::render('portal/property', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'status' => $company->status->value,
                'status_label' => $company->status->label(),
                'cancel_cutoff_days' => $company->portal_cancel_cutoff_days,
            ],
            'summary' => $statements->summary($company, $today),
            'canBook' => $company->status === CompanyStatus::Active,
            'businessDate' => $today->toDateString(),
        ]);
    }
}
