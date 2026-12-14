<?php

declare(strict_types=1);

namespace App\Http\Controllers\EInvoice;

use App\Actions\EInvoice\SubmitMonthlySummary;
use App\Http\Controllers\Controller;
use App\Http\Requests\EInvoice\SubmitMonthlySummaryRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

final class EInvoiceMonthlyController extends Controller
{
    public function store(SubmitMonthlySummaryRequest $request, Property $property, SubmitMonthlySummary $summarise): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $summarise($actor, $property, $request->month());
        $count = count($result['submissions']);
        $skipped = count($result['skipped_over_limit']);

        Toast::success(trans_choice(':count summary document sent to LHDN.|:count summary documents sent to LHDN.', $count, ['count' => $count]));
        if ($skipped > 0) {
            Toast::warning(trans_choice('One stay is over RM 10,000 and needs its own e-invoice.|:count stays are over RM 10,000 and need their own e-invoices.', $skipped, ['count' => $skipped]));
        }

        return to_route('finance.e-invoices.index', $property);
    }
}
