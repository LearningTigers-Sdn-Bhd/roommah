<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commissions;

use App\Enums\Commissions\CommissionPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commissions\CommissionBookingsRequest;
use App\Models\Property\Property;
use App\Services\Commissions\CommissionBookings;
use App\Services\Commissions\PayoutCycle;
use App\Services\Commissions\PropertyPayouts;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class PropertyPayoutController extends Controller
{
    public function index(CommissionBookingsRequest $request, Property $property, PayoutCycle $cycle, CommissionBookings $bookings, PropertyPayouts $payouts): InertiaResponse
    {
        $filters = $request->filters($cycle, $property);

        return Inertia::render('finance/payouts/index', [
            'property' => ['code' => $property->code, 'name' => $property->name],
            'summary' => $payouts->summary($property),
            'filters' => $filters,
            'periods' => CommissionPeriod::options(),
            'bookings' => $bookings->paginate($filters),
            'totals' => $bookings->totals($filters),
        ]);
    }

    public function vouchers(Property $property, PropertyPayouts $payouts): InertiaResponse
    {
        return Inertia::render('finance/payouts/vouchers', [
            'property' => ['code' => $property->code, 'name' => $property->name],
            'currency' => $property->settings->currency,
            'vouchers' => $payouts->vouchers($property),
        ]);
    }

    public function voucher(Property $property, string $payoutVoucher, PropertyPayouts $payouts): InertiaResponse
    {
        $voucher = $payouts->voucher($property, (int) $payoutVoucher);

        // The bank account in the snapshot stays with admins: the property sees totals only.
        return Inertia::render('finance/payouts/voucher', [
            'property' => ['code' => $property->code, 'name' => $property->name],
            'currency' => $property->settings->currency,
            'voucher' => [
                'id' => $voucher->id,
                'number' => $voucher->number,
                'period_start' => $voucher->period_start->toDateString(),
                'period_end' => $voucher->period_end->toDateString(),
                'due_on' => $voucher->due_on->toDateString(),
                'amount' => (string) $voucher->amount,
                'status' => $voucher->status->value,
                'paid_on' => $voucher->paid_on?->toDateString(),
                'paid_reference' => $voucher->paid_reference,
                'totals' => $voucher->snapshot['totals'] ?? [],
            ],
        ]);
    }
}
