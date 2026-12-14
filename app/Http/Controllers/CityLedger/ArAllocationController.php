<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\ReverseAllocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\AllocateArPaymentRequest;
use App\Http\Requests\CityLedger\ReverseAllocationRequest;
use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArPayment;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Services\CityLedger\ArPaymentRefusals;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Allocating a receipt to invoices and reversing an allocation.
 */
final class ArAllocationController extends Controller
{
    public function store(
        AllocateArPaymentRequest $request,
        Property $property,
        Company $company,
        ArPayment $payment,
        AllocateArPayment $allocateArPayment,
        ArPaymentRefusals $refusals,
    ): RedirectResponse {
        $result = $allocateArPayment($request->user(), $payment, $request->amounts());

        if ($result->isRefused()) {
            return back()->withErrors(['allocations' => $refusals->message((string) $result->refusal)]);
        }

        Toast::success(__('Payment allocated.'));

        return back();
    }

    public function reverse(
        ReverseAllocationRequest $request,
        Property $property,
        Company $company,
        ArPayment $payment,
        ArAllocation $allocation,
        ReverseAllocation $reverseAllocation,
        ArPaymentRefusals $refusals,
    ): RedirectResponse {
        $result = $reverseAllocation($request->user(), $allocation, (string) $request->validated('reason'));

        if ($result->isRefused()) {
            return back()->withErrors(['allocation' => $refusals->message((string) $result->refusal)]);
        }

        Toast::success(__('Allocation reversed. The money stays with the company as credit.'));

        return back();
    }
}
