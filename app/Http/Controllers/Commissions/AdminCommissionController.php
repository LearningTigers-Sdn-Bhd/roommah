<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commissions;

use App\Http\Controllers\Controller;
use App\Http\Requests\Commissions\CommissionBookingsRequest;
use App\Services\Commissions\CommissionBookings;
use App\Services\Commissions\CommissionTotals;
use App\Services\Commissions\PayoutCycle;
use App\Support\PageSize;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class AdminCommissionController extends Controller
{
    public function index(CommissionBookingsRequest $request, PayoutCycle $cycle, CommissionBookings $bookings, CommissionTotals $totals): InertiaResponse
    {
        $filters = $request->filters($cycle);

        return Inertia::render('admin/commissions/index', [
            'bookings' => $bookings->paginate($filters, PageSize::from($request->integer('per_page'))),
            'bookingTotals' => $bookings->totals($filters),
            'cards' => $totals->for(null),
            'properties' => $bookings->propertyOptions(),
        ]);
    }
}
